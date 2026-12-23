<?php

declare(strict_types=1);

namespace PacoGuio\Plugin\Pgdownloads\Leadgate\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

class Leadgate extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    private const COOKIE_NAME = 'pgd_lead_token';

    public static function getSubscribedEvents(): array
    {
        return [
            'onPgdownloadsAfterRenderList' => 'onAfterRenderList',
            'onPgdownloadsBeforeDownload'  => 'onBeforeDownload',
            'onAjaxLeadgate'               => 'onAjaxSubmitLead',
        ];
    }

    private function isGateRequired(): bool
    {
        if (!(int) $this->params->get('require_lead', 1)) {
            return false;
        }

        return !$this->hasValidLeadCookieOrSession();
    }

    private function hasValidLeadCookieOrSession(): bool
    {
        $app     = $this->getApplication();
        $session = $app->getSession();

        if ($session->get('pgd_lead_verified', false) === true) {
            return true;
        }

        $cookieVal = $app->getInput()->cookie->getString(self::COOKIE_NAME, '');
        if ($cookieVal === '' || strpos($cookieVal, '|') === false) {
            return false;
        }

        [$emailB64, $sig] = explode('|', $cookieVal, 2);
        $email = base64_decode($emailB64, true);

        if ($email === false || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $expectedSig = hash_hmac('sha256', $email, Factory::getConfig()->get('secret', 'pgdownloads'));
        if (hash_equals($expectedSig, $sig)) {
            $session->set('pgd_lead_verified', true);
            $session->set('pgd_lead_email', $email);
            return true;
        }

        return false;
    }

    public function onBeforeDownload(Event $event): void
    {
        $item = $event->getArgument('item');

        $session = $this->getApplication()->getSession();
        $email   = $session->get('pgd_lead_email', '');

        if ($email !== '') {
            $this->touchLeadDownload($email, (int) ($item->id ?? 0));
        }

        if (!$this->isGateRequired()) {
            return;
        }

        throw new \RuntimeException('Por favor, introduce tu nombre y correo electrónico para descargar este archivo.', 403);
    }

    public function onAjaxSubmitLead(Event $event): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();

        if (!Session::checkToken('post')) {
            $this->sendJson(['success' => false, 'message' => 'Token de seguridad caducado. Recarga la página.']);
            return;
        }

        $name    = trim($input->post->getString('lead_name', ''));
        $email   = trim(strtolower($input->post->getString('lead_email', '')));
        $privacy = $input->post->getInt('lead_privacy', 0);
        $itemId  = $input->post->getInt('item_id', 0);
        $source  = $input->post->getCmd('source', 'local');

        if (mb_strlen($name) < 2) {
            $this->sendJson(['success' => false, 'message' => 'Por favor, escribe tu nombre.']);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->sendJson(['success' => false, 'message' => 'Por favor, introduce un correo electrónico válido.']);
            return;
        }

        if ($privacy !== 1) {
            $this->sendJson(['success' => false, 'message' => 'Debes aceptar la política de privacidad para continuar.']);
            return;
        }

        // 1. Guardar respaldo ligero en #__pgdownloads_leads (si la tabla existe)
        $this->saveLeadToDatabase($name, $email, $itemId, $input->server->getString('REMOTE_ADDR', ''));

        // 2. Enviar contacto a la plataforma de Email Marketing configurada
        $this->syncToEmailMarketingProvider($name, $email, $itemId, $source);

        // 3. Emitir sesión y cookie firmada para recordar al visitante
        $session = $app->getSession();
        $session->set('pgd_lead_verified', true);
        $session->set('pgd_lead_email', $email);

        $days     = max(1, (int) $this->params->get('cookie_days', 180));
        $expires  = time() + ($days * 86400);
        $secret   = Factory::getConfig()->get('secret', 'pgdownloads');
        $tokenVal = base64_encode($email) . '|' . hash_hmac('sha256', $email, $secret);

        $input->cookie->set(
            self::COOKIE_NAME,
            $tokenVal,
            [
                'expires'  => $expires,
                'path'     => '/',
                'secure'   => $app->isHttpsForced() || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
                'httponly' => true,
                'samesite' => 'Lax',
            ]
        );

        // Usamos Uri::base() + index.php directo para evitar cualquier conflicto con SEF en respuestas AJAX
        $downloadUrl = Uri::base() . 'index.php?option=com_pgdownloads&task=download.execute&source=' . urlencode($source) . '&id=' . $itemId;

        $this->sendJson([
            'success'     => true,
            'downloadUrl' => $downloadUrl,
        ]);
    }

    private function saveLeadToDatabase(string $name, string $email, int $itemId, string $ip): void
    {
        try {
            $db  = $this->getDatabase();
            $now = Factory::getDate()->toSql();

            $checkQuery = $db->getQuery(true)
                ->select('id')
                ->from($db->quoteName('#__pgdownloads_leads'))
                ->where($db->quoteName('email') . ' = :email')
                ->bind(':email', $email, ParameterType::STRING);
            $existingId = (int) $db->setQuery($checkQuery)->loadResult();

            if ($existingId > 0) {
                $upd = $db->getQuery(true)
                    ->update($db->quoteName('#__pgdownloads_leads'))
                    ->set($db->quoteName('name') . ' = :name')
                    ->set($db->quoteName('last_download') . ' = :now')
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':name', $name, ParameterType::STRING)
                    ->bind(':now', $now, ParameterType::STRING)
                    ->bind(':id', $existingId, ParameterType::INTEGER);
                $db->setQuery($upd)->execute();
            } else {
                $ins = $db->getQuery(true)
                    ->insert($db->quoteName('#__pgdownloads_leads'))
                    ->columns(['name', 'email', 'item_id', 'downloads_count', 'ip_address', 'created', 'last_download'])
                    ->values(':name, :email, :item_id, 0, :ip, :created, :last_dl')
                    ->bind(':name', $name, ParameterType::STRING)
                    ->bind(':email', $email, ParameterType::STRING)
                    ->bind(':item_id', $itemId, ParameterType::INTEGER)
                    ->bind(':ip', $ip, ParameterType::STRING)
                    ->bind(':created', $now, ParameterType::STRING)
                    ->bind(':last_dl', $now, ParameterType::STRING);
                $db->setQuery($ins)->execute();

                $this->sendNotificationEmail($name, $email, $itemId);
            }
        } catch (\Throwable $e) {
            // Si la tabla no existe aún, no bloqueamos el envío de cookie ni la descarga
        }
    }

    private function syncToEmailMarketingProvider(string $name, string $email, int $itemId, string $source): void
    {
        $provider = (string) $this->params->get('provider', 'none');
        if ($provider === 'none') {
            return;
        }

        try {
            $options = new Registry(['timeout' => 6]);
            $http    = (new HttpFactory())->getHttp($options);

            switch ($provider) {
                case 'brevo':
                    $apiKey = trim((string) $this->params->get('brevo_api_key', ''));
                    $listId = (int) $this->params->get('brevo_list_id', 2);
                    if ($apiKey !== '') {
                        $payload = json_encode([
                            'email'         => $email,
                            'attributes'    => ['NOMBRE' => $name, 'FIRSTNAME' => $name],
                            'listIds'       => $listId > 0 ? [$listId] : [],
                            'updateEnabled' => true,
                        ]);
                        $http->post(
                            'https://api.brevo.com/v3/contacts',
                            $payload,
                            [
                                'api-key'      => $apiKey,
                                'Content-Type' => 'application/json',
                                'Accept'       => 'application/json',
                            ]
                        );
                    }
                    break;

                case 'mailerlite':
                    $apiKey  = trim((string) $this->params->get('mailerlite_api_key', ''));
                    $groupId = trim((string) $this->params->get('mailerlite_group_id', ''));
                    if ($apiKey !== '') {
                        $body = [
                            'email'  => $email,
                            'fields' => ['name' => $name],
                        ];
                        if ($groupId !== '') {
                            $body['groups'] = [$groupId];
                        }
                        $http->post(
                            'https://connect.mailerlite.com/api/subscribers',
                            json_encode($body),
                            [
                                'Authorization' => 'Bearer ' . $apiKey,
                                'Content-Type'  => 'application/json',
                                'Accept'        => 'application/json',
                            ]
                        );
                    }
                    break;

                case 'mailchimp':
                    $apiKey = trim((string) $this->params->get('mailchimp_api_key', ''));
                    $listId = trim((string) $this->params->get('mailchimp_list_id', ''));
                    if ($apiKey !== '' && $listId !== '' && strpos($apiKey, '-') !== false) {
                        [, $dc]   = explode('-', $apiKey, 2);
                        $hash     = md5($email);
                        $status   = (int) $this->params->get('mailchimp_double_optin', 0) ? 'pending' : 'subscribed';
                        $endpoint = sprintf('https://%s.api.mailchimp.com/3.0/lists/%s/members/%s', $dc, $listId, $hash);
                        $payload  = json_encode([
                            'email_address' => $email,
                            'status_if_new' => $status,
                            'status'        => $status,
                            'merge_fields'  => ['FNAME' => $name],
                        ]);
                        $http->put(
                            $endpoint,
                            $payload,
                            [
                                'Authorization' => 'Basic ' . base64_encode('user:' . $apiKey),
                                'Content-Type'  => 'application/json',
                            ]
                        );
                    }
                    break;

                case 'activecampaign':
                    $apiUrl = rtrim(trim((string) $this->params->get('ac_api_url', '')), '/');
                    $apiKey = trim((string) $this->params->get('ac_api_key', ''));
                    $listId = (int) $this->params->get('ac_list_id', 1);
                    if ($apiUrl !== '' && $apiKey !== '') {
                        $headers = [
                            'Api-Token'    => $apiKey,
                            'Content-Type' => 'application/json',
                            'Accept'       => 'application/json',
                        ];
                        $resp = $http->post(
                            $apiUrl . '/api/3/contact/sync',
                            json_encode([
                                'contact' => [
                                    'email'     => $email,
                                    'firstName' => $name,
                                ],
                            ]),
                            $headers
                        );
                        $resData   = json_decode((string) $resp->body, true);
                        $contactId = (int) ($resData['contact']['id'] ?? 0);
                        if ($contactId > 0 && $listId > 0) {
                            $http->post(
                                $apiUrl . '/api/3/contactLists',
                                json_encode([
                                    'contactList' => [
                                        'list'    => $listId,
                                        'contact' => $contactId,
                                        'status'  => 1,
                                    ],
                                ]),
                                $headers
                            );
                        }
                    }
                    break;

                case 'acumbamail':
                    $apiKey = trim((string) $this->params->get('acumba_api_key', ''));
                    $listId = (int) $this->params->get('acumba_list_id', 1);
                    if ($apiKey !== '' && $listId > 0) {
                        $http->post(
                            'https://acumbamail.com/api/1/addSubscriber/',
                            [
                                'auth_token'           => $apiKey,
                                'list_id'              => $listId,
                                'merge_fields[email]'  => $email,
                                'merge_fields[nombre]' => $name,
                                'update_subscriber'    => 1,
                            ]
                        );
                    }
                    break;

                case 'webhook':
                    $webhookUrl = trim((string) $this->params->get('webhook_url', ''));
                    if ($webhookUrl !== '') {
                        $http->post(
                            $webhookUrl,
                            json_encode([
                                'name'    => $name,
                                'email'   => $email,
                                'item_id' => $itemId,
                                'source'  => $source,
                                'date'    => gmdate('c'),
                            ]),
                            ['Content-Type' => 'application/json']
                        );
                    }
                    break;
            }
        } catch (\Throwable $e) {
        }
    }

    private function touchLeadDownload(string $email, int $itemId): void
    {
        try {
            $db  = $this->getDatabase();
            $now = Factory::getDate()->toSql();
            $upd = $db->getQuery(true)
                ->update($db->quoteName('#__pgdownloads_leads'))
                ->set($db->quoteName('downloads_count') . ' = ' . $db->quoteName('downloads_count') . ' + 1')
                ->set($db->quoteName('last_download') . ' = :now')
                ->where($db->quoteName('email') . ' = :email')
                ->bind(':now', $now, ParameterType::STRING)
                ->bind(':email', $email, ParameterType::STRING);
            $db->setQuery($upd)->execute();
        } catch (\Throwable $e) {
        }
    }

    private function sendNotificationEmail(string $name, string $email, int $itemId): void
    {
        $notifyTo = trim((string) $this->params->get('notify_email', ''));
        if ($notifyTo === '' || !filter_var($notifyTo, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient($notifyTo);
            $mailer->setSubject('Nuevo suscriptor desde Descargas PG');
            $mailer->setBody(
                "Un visitante ha dejado sus datos para el newsletter y ha descargado un recurso:\n\n"
                . "Nombre: {$name}\n"
                . "Correo: {$email}\n"
                . "ID Recurso: {$itemId}\n"
            );
            $mailer->Send();
        } catch (\Throwable $e) {
        }
    }

    private function sendJson(array $payload): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->getApplication()->close();
    }

    public function onAfterRenderList(Event $event): void
    {
        if (!$this->isGateRequired()) {
            return;
        }

        // Contenido personalizable
        $iconRaw        = trim((string) $this->params->get('modal_icon', ''));
        $iconClean      = $iconRaw !== '' ? explode('#', $iconRaw, 2)[0] : '';
        $iconHtml       = $iconClean !== ''
            ? '<div class="pgd-lead-icon"><img src="' . htmlspecialchars(Uri::root() . ltrim($iconClean, '/'), ENT_QUOTES, 'UTF-8') . '" alt=""></div>'
            : '';

        $title          = htmlspecialchars((string) $this->params->get('modal_title', 'Descarga gratuita'), ENT_QUOTES, 'UTF-8');
        $showBadge      = (int) $this->params->get('show_item_badge', 1);
        $badgeHtml      = $showBadge ? '<p id="pgd-lead-item-name" class="pgd-lead-badge"></p>' : '';

        $subtitleRaw    = trim((string) $this->params->get('modal_subtitle', 'Introduce tu nombre y correo electrónico para iniciar la descarga.'));
        $subtitleHtml   = $subtitleRaw !== '' ? '<div class="pgd-lead-subtitle">' . $subtitleRaw . '</div>' : '';

        $nameLabel      = htmlspecialchars((string) $this->params->get('name_label', 'Tu nombre'), ENT_QUOTES, 'UTF-8');
        $namePh         = htmlspecialchars((string) $this->params->get('name_placeholder', 'Ej. Carlos'), ENT_QUOTES, 'UTF-8');
        $emailLabel     = htmlspecialchars((string) $this->params->get('email_label', 'Tu correo electrónico'), ENT_QUOTES, 'UTF-8');
        $emailPh        = htmlspecialchars((string) $this->params->get('email_placeholder', 'tu@correo.com'), ENT_QUOTES, 'UTF-8');
        $privacy        = htmlspecialchars((string) $this->params->get('privacy_label', 'Acepto la política de privacidad'), ENT_QUOTES, 'UTF-8');
        $privacyUrl     = trim((string) $this->params->get('privacy_url', ''));
        $privacyLink    = $privacyUrl !== ''
            ? ' <a href="' . htmlspecialchars($privacyUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener" class="pgd-lead-privacy-link">(Leer política)</a>'
            : '';

        $submitLabel    = htmlspecialchars((string) $this->params->get('submit_label', 'Continuar y descargar'), ENT_QUOTES, 'UTF-8');
        $submitLabelJs  = json_encode((string) $this->params->get('submit_label', 'Continuar y descargar'), JSON_UNESCAPED_UNICODE);
        $footerNoteRaw  = trim((string) $this->params->get('footer_note', ''));
        $footerNoteHtml = $footerNoteRaw !== ''
            ? '<p class="pgd-lead-footer-note">' . htmlspecialchars($footerNoteRaw, ENT_QUOTES, 'UTF-8') . '</p>'
            : '';

        // Diseño visual personalizable
        $modalWidth     = max(300, (int) $this->params->get('modal_width', 460));
        $modalPadding   = max(12, (int) $this->params->get('modal_padding', 28));
        $modalRadius    = max(0, (int) $this->params->get('modal_radius', 14));
        $backdropBlur   = (int) $this->params->get('backdrop_blur', 1) ? 'blur(4px)' : 'none';
        $backdropOp     = htmlspecialchars((string) $this->params->get('backdrop_opacity', '0.6'), ENT_QUOTES, 'UTF-8');

        $modalBg        = htmlspecialchars((string) $this->params->get('modal_bg', '#ffffff'), ENT_QUOTES, 'UTF-8');
        $modalBorder    = htmlspecialchars((string) $this->params->get('modal_border', '#e2e8f0'), ENT_QUOTES, 'UTF-8');
        $titleColor     = htmlspecialchars((string) $this->params->get('modal_title_color', '#0f172a'), ENT_QUOTES, 'UTF-8');
        $textColor      = htmlspecialchars((string) $this->params->get('modal_text_color', '#475569'), ENT_QUOTES, 'UTF-8');
        $badgeBg        = htmlspecialchars((string) $this->params->get('badge_bg', '#eff6ff'), ENT_QUOTES, 'UTF-8');
        $badgeText      = htmlspecialchars((string) $this->params->get('badge_text', '#1d4ed8'), ENT_QUOTES, 'UTF-8');
        $btnBg          = htmlspecialchars((string) $this->params->get('btn_bg', '#2563eb'), ENT_QUOTES, 'UTF-8');
        $btnText        = htmlspecialchars((string) $this->params->get('btn_text', '#ffffff'), ENT_QUOTES, 'UTF-8');
        $customCss      = strip_tags((string) $this->params->get('custom_css', ''));

        $token          = Session::getFormToken();
        $ajaxUrl        = Uri::base() . 'index.php?option=com_ajax&plugin=leadgate&group=pgdownloads&format=raw';

        $html = <<<HTML
<div id="pgd-lead-backdrop" class="pgd-lead-backdrop" hidden>
    <div class="pgd-lead-modal" role="dialog" aria-modal="true" aria-labelledby="pgd-lead-title">
        <button type="button" id="pgd-lead-close" class="pgd-lead-close" aria-label="Cerrar">&times;</button>
        {$iconHtml}
        <h3 id="pgd-lead-title" class="pgd-lead-title">{$title}</h3>
        {$badgeHtml}
        {$subtitleHtml}
        <form id="pgd-lead-form">
            <div class="mb-3">
                <label for="pgd-lead-name" class="form-label pgd-lead-label">{$nameLabel}</label>
                <input type="text" id="pgd-lead-name" name="lead_name" class="form-control pgd-lead-input" required minlength="2" placeholder="{$namePh}">
            </div>
            <div class="mb-3">
                <label for="pgd-lead-email" class="form-label pgd-lead-label">{$emailLabel}</label>
                <input type="email" id="pgd-lead-email" name="lead_email" class="form-control pgd-lead-input" required placeholder="{$emailPh}">
            </div>
            <div class="form-check mb-3">
                <input type="checkbox" id="pgd-lead-privacy" name="lead_privacy" value="1" class="form-check-input" required>
                <label for="pgd-lead-privacy" class="form-check-label small pgd-lead-label">{$privacy}{$privacyLink}</label>
            </div>
            <div id="pgd-lead-error" class="alert alert-danger py-2 small" hidden></div>
            <button type="submit" id="pgd-lead-submit" class="pgd-lead-submit-btn w-100">{$submitLabel}</button>
            {$footerNoteHtml}
        </form>
    </div>
</div>
<style>
.pgd-lead-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, {$backdropOp});
    backdrop-filter: {$backdropBlur};
    -webkit-backdrop-filter: {$backdropBlur};
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 99999;
    padding: 1rem;
}
.pgd-lead-backdrop[hidden] { display: none !important; }
.pgd-lead-modal {
    position: relative;
    background: {$modalBg};
    border: 1px solid {$modalBorder};
    color: {$textColor};
    width: 100%;
    max-width: {$modalWidth}px;
    border-radius: {$modalRadius}px;
    padding: {$modalPadding}px;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.28);
}
.pgd-lead-close {
    position: absolute;
    top: 0.75rem;
    right: 1rem;
    background: none;
    border: 0;
    font-size: 1.75rem;
    line-height: 1;
    color: {$textColor};
    opacity: 0.7;
    cursor: pointer;
}
.pgd-lead-close:hover { opacity: 1; }
.pgd-lead-icon {
    margin-bottom: 0.85rem;
}
.pgd-lead-icon img {
    max-height: 52px;
    width: auto;
    display: block;
}
.pgd-lead-title {
    margin: 0 0 0.45rem 0;
    font-size: 1.4rem;
    font-weight: 700;
    color: {$titleColor};
}
.pgd-lead-badge {
    display: inline-block;
    background: {$badgeBg};
    color: {$badgeText};
    font-size: 0.8rem;
    font-weight: 600;
    padding: 0.25rem 0.7rem;
    border-radius: 6px;
    margin-bottom: 0.75rem;
}
.pgd-lead-subtitle {
    color: {$textColor};
    font-size: 0.94rem;
    line-height: 1.5;
    margin-bottom: 1.15rem;
}
.pgd-lead-subtitle p:last-child { margin-bottom: 0; }
.pgd-lead-label { color: {$textColor}; font-weight: 500; }
.pgd-lead-input {
    border-radius: calc({$modalRadius}px * 0.6);
    border-color: {$modalBorder};
}
.pgd-lead-privacy-link {
    color: {$btnBg};
    text-decoration: underline;
}
.pgd-lead-submit-btn {
    background: {$btnBg};
    color: {$btnText};
    border: 0;
    padding: 0.7rem 1.25rem;
    border-radius: calc({$modalRadius}px * 0.65);
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: opacity 0.2s ease;
}
.pgd-lead-submit-btn:hover { opacity: 0.92; }
.pgd-lead-submit-btn:disabled { opacity: 0.65; cursor: not-allowed; }
.pgd-lead-footer-note {
    margin: 0.75rem 0 0 0;
    text-align: center;
    font-size: 0.78rem;
    color: {$textColor};
    opacity: 0.8;
}
{$customCss}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const backdrop   = document.getElementById('pgd-lead-backdrop');
    const closeBtn   = document.getElementById('pgd-lead-close');
    const form       = document.getElementById('pgd-lead-form');
    const errorBox   = document.getElementById('pgd-lead-error');
    const itemName   = document.getElementById('pgd-lead-item-name');
    const submitBt   = document.getElementById('pgd-lead-submit');
    const defaultTxt = {$submitLabelJs};

    if (!backdrop || !form) return;

    let unlocked = false;
    let pendingItemId = 0;
    let pendingSource = 'local';
    let pendingTarget = '';

    document.querySelectorAll('.pgd-download-trigger').forEach(link => {
        link.addEventListener('click', (e) => {
            if (unlocked) return;
            e.preventDefault();
            pendingItemId = link.dataset.itemId || 0;
            pendingSource = link.dataset.source || 'local';
            pendingTarget = link.getAttribute('target') || '';
            if (itemName) itemName.textContent = link.dataset.itemTitle || '';
            if (errorBox) errorBox.hidden = true;
            backdrop.hidden = false;
        });
    });

    const closeModal = () => { backdrop.hidden = true; };
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', (e) => { if (e.target === backdrop) closeModal(); });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (errorBox) errorBox.hidden = true;
        submitBt.disabled = true;
        submitBt.textContent = 'Procesando...';

        const fd = new FormData(form);
        fd.append('item_id', pendingItemId);
        fd.append('source', pendingSource);
        fd.append('{$token}', '1');

        try {
            const resp = await fetch('{$ajaxUrl}', { method: 'POST', body: fd });
            const data = await resp.json();

            if (!data.success) {
                if (errorBox) {
                    errorBox.textContent = data.message || 'Error al validar los datos.';
                    errorBox.hidden = false;
                }
                submitBt.disabled = false;
                submitBt.textContent = defaultTxt;
                return;
            }

            unlocked = true;
            closeModal();
            if (pendingTarget === '_blank') {
                window.open(data.downloadUrl, '_blank', 'noopener');
            } else {
                window.location.href = data.downloadUrl;
            }
        } catch (err) {
            if (errorBox) {
                errorBox.textContent = 'Error al conectar con el servidor (' + (err.message || '404') + '). Comprueba que el plugin leadgate esté habilitado.';
                errorBox.hidden = false;
            }
            submitBt.disabled = false;
            submitBt.textContent = defaultTxt;
        }
    });
});
</script>
HTML;

        $results   = $event->getArgument('result', []) ?: [];
        $results[] = $html;
        $event->setArgument('result', $results);
    }
}
