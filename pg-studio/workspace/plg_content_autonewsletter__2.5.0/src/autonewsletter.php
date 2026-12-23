<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  Content.autonewsletter
 *
 * @copyright   (C) 2026 Paco Guio <https://pacoguio.com>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Component\Content\Site\Helper\RouteHelper;

class PlgContentAutonewsletter extends CMSPlugin
{
    private function tr($key, ...$args)
    {
        $this->loadLanguage();
        $translated = Text::_($key);

        if ($translated === $key) {
            $fallbacks = [
                'PLG_CONTENT_AUTONEWSLETTER_MSG_SENT_SUCCESS'   => 'Auto Newsletter: ¡Boletín enviado con éxito vía %s a la lista #%s! El interruptor ha vuelto automáticamente a No.',
                'PLG_CONTENT_AUTONEWSLETTER_MSG_SENT_ERROR'     => 'Auto Newsletter: No se pudo enviar el boletín a través de %s. Revisa tu Clave API, el remitente verificado o activa el Registro de diagnóstico en el plugin.',
                'PLG_CONTENT_AUTONEWSLETTER_MSG_NOT_PUBLISHED'  => 'Auto Newsletter: El envío está activado en Sí, pero el artículo no se ha enviado porque aún no está en estado Publicado.',
                'PLG_CONTENT_AUTONEWSLETTER_MSG_NO_CAT_MAP'     => 'Auto Newsletter: El envío está activado en Sí, pero la categoría de este artículo no tiene ninguna lista asignada en la configuración del plugin.',
                'PLG_CONTENT_AUTONEWSLETTER_MSG_MISSING_CONFIG' => 'Auto Newsletter: Falta configurar la Clave API o el correo del remitente en los ajustes del plugin.',
                'PLG_CONTENT_AUTONEWSLETTER_MSG_SCHEDULED'      => 'Auto Newsletter: Artículo programado para el %s. El interruptor queda activado en Sí y el boletín se enviará automáticamente en cuanto llegue esa fecha y hora.',
            ];
            $translated = $fallbacks[$key] ?? $key;
        }

        return !empty($args) ? sprintf($translated, ...$args) : $translated;
    }

    private function logDebug($message)
    {
        if ((int) $this->params->get('debug_log', 0) !== 1) {
            return;
        }
        $logFile = __DIR__ . '/autonewsletter_log.txt';
        @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL, FILE_APPEND);
    }

    /**
     * Comprueba en segundo plano (máximo una vez cada 60 segundos, sin ralentizar la web)
     * si algún artículo programado con fecha futura ya ha llegado a su hora de publicación
     * y tiene el interruptor en Sí, lanzando su boletín automáticamente.
     */
    public function onAfterInitialise()
    {
        try {
            $app = Factory::getApplication();
            if (!$app->isClient('site') && !$app->isClient('administrator')) {
                return;
            }

            // Evitar ejecutar la consulta en cada imagen/AJAX; comprobar cada 60s
            $stampFile = __DIR__ . '/.last_schedule_check';
            $nowTs = time();
            if (is_file($stampFile) && ($nowTs - (int) @filemtime($stampFile)) < 60) {
                return;
            }
            @touch($stampFile);

            $db = Factory::getDbo();
            $nullDate = $db->getNullDate();
            $nowSql = Factory::getDate('now', 'UTC')->toSql();

            // Buscar artículos publicados, con interruptor en '1' y fecha de inicio ya cumplida
            $query = $db->getQuery(true)
                ->select([
                    $db->quoteName('c.id'),
                    $db->quoteName('c.title'),
                    $db->quoteName('c.alias'),
                    $db->quoteName('c.catid'),
                    $db->quoteName('c.language'),
                    $db->quoteName('c.introtext'),
                    $db->quoteName('c.fulltext'),
                    $db->quoteName('c.state'),
                    $db->quoteName('c.publish_up'),
                    $db->quoteName('f.id', 'field_id'),
                ])
                ->from($db->quoteName('#__content', 'c'))
                ->join('INNER', $db->quoteName('#__fields', 'f') . ' ON ' . $db->quoteName('f.context') . ' = ' . $db->quote('com_content.article') . ' AND ' . $db->quoteName('f.name') . ' = ' . $db->quote('enviar-por-newsletter'))
                ->join('INNER', $db->quoteName('#__fields_values', 'v') . ' ON ' . $db->quoteName('v.field_id') . ' = ' . $db->quoteName('f.id') . ' AND ' . $db->quoteName('v.item_id') . ' = ' . $db->quoteName('c.id'))
                ->where($db->quoteName('c.state') . ' = 1')
                ->where($db->quoteName('v.value') . ' = ' . $db->quote('1'))
                ->where('(' . $db->quoteName('c.publish_up') . ' IS NULL OR ' . $db->quoteName('c.publish_up') . ' = ' . $db->quote($nullDate) . ' OR ' . $db->quoteName('c.publish_up') . ' <= ' . $db->quote($nowSql) . ')')
                ->setLimit(5);

            $db->setQuery($query);
            $dueArticles = $db->loadObjectList();

            if (empty($dueArticles)) {
                return;
            }

            foreach ($dueArticles as $item) {
                // Bloqueo atómico: cambiar v.value de '1' a '0' antes de enviar para impedir duplicados
                $lockQuery = $db->getQuery(true)
                    ->update($db->quoteName('#__fields_values'))
                    ->set($db->quoteName('value') . ' = ' . $db->quote('0'))
                    ->where($db->quoteName('field_id') . ' = ' . (int) $item->field_id)
                    ->where($db->quoteName('item_id') . ' = ' . (int) $item->id)
                    ->where($db->quoteName('value') . ' = ' . $db->quote('1'));
                $db->setQuery($lockQuery);
                $db->execute();

                if ($db->getAffectedRows() !== 1) {
                    continue;
                }

                $this->logDebug("Programado cumplido -> Disparando envío automático para Artículo ID: {$item->id} ({$item->title})");
                $ok = $this->dispatchArticleNewsletter($item, false);

                if (!$ok) {
                    // Si falló el envío por error temporal de red/API, volver a dejarlo en '1' para reintentar
                    $revertQuery = $db->getQuery(true)
                        ->update($db->quoteName('#__fields_values'))
                        ->set($db->quoteName('value') . ' = ' . $db->quote('1'))
                        ->where($db->quoteName('field_id') . ' = ' . (int) $item->field_id)
                        ->where($db->quoteName('item_id') . ' = ' . (int) $item->id);
                    $db->setQuery($revertQuery);
                    $db->execute();
                }
            }
        } catch (\Throwable $e) {
            // Nunca interrumpir la carga pública de la web
        }
    }

    public function onContentPrepareForm($form, $data)
    {
        if (!($form instanceof \Joomla\CMS\Form\Form)) {
            return true;
        }

        $formName = $form->getName();
        if ($formName !== 'com_content.article' && $formName !== 'com_content.form') {
            return true;
        }

        try {
            $app = Factory::getApplication();
            $doc = $app->getDocument();
            if ($doc->getType() !== 'html') {
                return true;
            }

            $js = <<<'JS'
document.addEventListener('DOMContentLoaded', function () {
    function updateAutoNewsletterTabBadge() {
        var select = document.querySelector('[name="jform[com_fields][enviar-por-newsletter]"]');
        if (!select) return;

        var val = (select.value || '').trim();
        var isYes = (val === '1' || val.toLowerCase().indexOf('sí') === 0 || val.toLowerCase().indexOf('yes') === 0);

        var tabButtons = document.querySelectorAll('button[role="tab"], .nav-link, joomla-tab-button');
        tabButtons.forEach(function (btn) {
            var text = (btn.textContent || '').trim();
            if (text.indexOf('Auto Newsletter') !== -1) {
                var dot = btn.querySelector('.anl-status-dot');
                if (!dot) {
                    dot = document.createElement('span');
                    dot.className = 'anl-status-dot';
                    dot.style.display = 'inline-block';
                    dot.style.width = '10px';
                    dot.style.height = '10px';
                    dot.style.borderRadius = '50%';
                    dot.style.marginLeft = '7px';
                    dot.style.verticalAlign = 'middle';
                    dot.style.transition = 'background-color 0.2s ease, box-shadow 0.2s ease';
                    btn.appendChild(dot);
                }
                if (isYes) {
                    dot.style.backgroundColor = '#198754';
                    dot.style.boxShadow = '0 0 0 2px rgba(25, 135, 84, 0.25)';
                    dot.title = 'Envío activado: se enviará al publicar (o en la fecha programada)';
                } else {
                    dot.style.backgroundColor = '#dc3545';
                    dot.style.boxShadow = '0 0 0 2px rgba(220, 53, 69, 0.2)';
                    dot.title = 'Envío desactivado (No)';
                }
            }
        });
    }

    setTimeout(updateAutoNewsletterTabBadge, 150);
    setTimeout(updateAutoNewsletterTabBadge, 600);

    document.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'jform[com_fields][enviar-por-newsletter]') {
            updateAutoNewsletterTabBadge();
        }
    });
});
JS;
            $doc->addScriptDeclaration($js);
        } catch (\Throwable $e) {
            // No interrumpir nunca la carga del formulario
        }

        return true;
    }

    public function onContentAfterSave($context, $article, $isNew, $data = [])
    {
        if ($context !== 'com_content.article' && $context !== 'com_content.form') {
            return;
        }

        $this->loadLanguage();
        $app = Factory::getApplication();
        $this->logDebug("Evento guardar -> Artículo ID: {$article->id} | Estado: {$article->state} | CatID: {$article->catid} | publish_up: " . ($article->publish_up ?? 'null'));

        $fieldAlias = 'enviar-por-newsletter';
        $shouldSend = '';

        if (is_array($data) && isset($data['com_fields'][$fieldAlias])) {
            $shouldSend = trim((string) $data['com_fields'][$fieldAlias]);
        }

        if ($shouldSend === '') {
            try {
                $jform = $app->input->post->get('jform', [], 'array');
                if (isset($jform['com_fields'][$fieldAlias])) {
                    $shouldSend = trim((string) $jform['com_fields'][$fieldAlias]);
                }
            } catch (\Throwable $e) {
                // Ignorar
            }
        }

        if ($shouldSend === '') {
            $db = Factory::getDbo();
            $query = $db->getQuery(true)
                ->select($db->quoteName('v.value'))
                ->from($db->quoteName('#__fields_values', 'v'))
                ->join('INNER', $db->quoteName('#__fields', 'f') . ' ON ' . $db->quoteName('f.id') . ' = ' . $db->quoteName('v.field_id'))
                ->where($db->quoteName('f.name') . ' = ' . $db->quote($fieldAlias))
                ->where($db->quoteName('v.item_id') . ' = ' . (int) $article->id);
            $db->setQuery($query);
            $shouldSend = trim((string) $db->loadResult());
        }

        $isAffirmative = ($shouldSend === '1' || mb_stripos($shouldSend, 'Sí') === 0 || mb_stripos($shouldSend, 'Yes') === 0);
        if (!$isAffirmative) {
            $this->logDebug("Detenido: El interruptor está en No ('{$shouldSend}').");
            return;
        }

        if ((int) $article->state !== 1) {
            $this->logDebug("Detenido: El artículo no está en estado Publicado (state != 1).");
            $app->enqueueMessage($this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_NOT_PUBLISHED'), 'warning');
            return;
        }

        // Comprobar si el artículo tiene una fecha de publicación programada en el futuro
        $db = Factory::getDbo();
        $nullDate = $db->getNullDate();
        $publishUp = trim((string) ($article->publish_up ?? ''));

        if ($publishUp !== '' && $publishUp !== $nullDate) {
            try {
                $publishDateUtc = Factory::getDate($publishUp, 'UTC');
                $nowUtc = Factory::getDate('now', 'UTC');

                if ($publishDateUtc->toUnix() > ($nowUtc->toUnix() + 10)) {
                    // Convertir a la zona horaria configurada en Joomla para mostrarla clara al usuario
                    $tzName = $app->get('offset', 'UTC');
                    $localDate = Factory::getDate($publishUp, 'UTC');
                    $localDate->setTimezone(new \DateTimeZone($tzName));
                    $formattedDate = $localDate->format('d/m/Y H:i', true);

                    $this->logDebug("Programado: Se pospone el envío hasta {$publishUp} UTC ({$formattedDate} {$tzName}).");
                    $app->enqueueMessage(
                        $this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_SCHEDULED', $formattedDate),
                        'info'
                    );
                    return;
                }
            } catch (\Throwable $e) {
                $this->logDebug("Aviso al evaluar publish_up: " . $e->getMessage());
            }
        }

        // Envío inmediato
        $sent = $this->dispatchArticleNewsletter($article, true);

        if ($sent) {
            $updateQuery = $db->getQuery(true)
                ->update($db->quoteName('#__fields_values', 'v'))
                ->join('INNER', $db->quoteName('#__fields', 'f') . ' ON ' . $db->quoteName('f.id') . ' = ' . $db->quoteName('v.field_id'))
                ->set($db->quoteName('v.value') . ' = ' . $db->quote('0'))
                ->where($db->quoteName('f.name') . ' = ' . $db->quote($fieldAlias))
                ->where($db->quoteName('v.item_id') . ' = ' . (int) $article->id);
            $db->setQuery($updateQuery);
            $db->execute();
        }
    }

    /**
     * Construye y envía la campaña de newsletter para un artículo dado.
     */
    private function dispatchArticleNewsletter($article, $showUiMessages = true)
    {
        $app = Factory::getApplication();

        $platform    = trim((string) $this->params->get('platform', 'brevo'));
        $apiKey      = trim((string) $this->params->get('api_key', ''));
        $apiSecret   = trim((string) $this->params->get('api_secret', ''));
        $senderEmail = trim((string) $this->params->get('sender_email', ''));
        $senderName  = trim((string) $this->params->get('sender_name', ''));
        $rawMap      = $this->params->get('category_map');

        if (empty($apiKey) || empty($senderEmail)) {
            $this->logDebug("Detenido: Falta Clave API o Correo remitente en la configuración del plugin.");
            if ($showUiMessages) {
                $app->enqueueMessage($this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_MISSING_CONFIG'), 'error');
            }
            return false;
        }

        $categoryMap = json_decode(json_encode($rawMap), true);
        if (empty($categoryMap) || !is_array($categoryMap)) {
            $this->logDebug("Detenido: No hay ninguna categoría asignada en la tabla del plugin.");
            if ($showUiMessages) {
                $app->enqueueMessage($this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_NO_CAT_MAP'), 'warning');
            }
            return false;
        }

        $catId  = (int) $article->catid;
        $listId = '';

        foreach ($categoryMap as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (isset($row['joomla_catid']) && (int) $row['joomla_catid'] === $catId && isset($row['platform_list_id']) && trim((string) $row['platform_list_id']) !== '') {
                $listId = trim((string) $row['platform_list_id']);
                break;
            }
        }

        if ($listId === '') {
            $this->logDebug("Detenido: La categoría ID {$catId} no tiene ninguna lista asignada en el plugin.");
            if ($showUiMessages) {
                $app->enqueueMessage($this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_NO_CAT_MAP'), 'warning');
            }
            return false;
        }

        $this->logDebug("Plataforma: {$platform} | Lista destino: {$listId} | Artículo ID: {$article->id}");

        $title      = $article->title;
        $slug       = $article->id . ':' . $article->alias;
        $route      = RouteHelper::getArticleRoute($slug, $catId, $article->language);
        $articleUrl = Route::link('site', $route, false, 0, true);

        $excerptLen = max(50, (int) $this->params->get('excerpt_length', 260));
        $rawText    = strip_tags($article->introtext ?: $article->fulltext);
        $excerpt    = mb_substr(trim(preg_replace('/\s+/', ' ', $rawText)), 0, $excerptLen) . '...';

        $introText   = htmlspecialchars((string) $this->params->get('email_intro', 'Acabo de publicar un nuevo artículo dentro de los temas que elegiste seguir:'), ENT_QUOTES, 'UTF-8');
        $buttonText  = htmlspecialchars((string) $this->params->get('button_text', 'Leer el artículo completo'), ENT_QUOTES, 'UTF-8');
        $buttonColor = htmlspecialchars((string) $this->params->get('button_color', '#e65c2e'), ENT_QUOTES, 'UTF-8');
        $unsubTag    = $this->getUnsubscribeTag($platform);

        $htmlContent = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; color: #222222; line-height: 1.6;">
            <p>Hola,</p>
            <p>' . $introText . '</p>
            <h2 style="color: #111111; margin-top: 24px;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>
            <p style="color: #555555;">' . htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8') . '</p>
            <p style="margin: 30px 0;">
                <a href="' . htmlspecialchars($articleUrl, ENT_QUOTES, 'UTF-8') . '" style="background-color: ' . $buttonColor . '; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 6px; font-weight: bold; display: inline-block;">' . $buttonText . '</a>
            </p>
            <hr style="border: none; border-top: 1px solid #eeeeee; margin: 30px 0;">
            <p style="font-size: 12px; color: #888888;">Recibes este correo porque estás suscrito a esta categoría. Puedes <a href="' . $unsubTag . '" style="color: #888888;">darte de baja aquí</a>.</p>
        </div>';

        $sent = false;
        switch ($platform) {
            case 'brevo':
                $sent = $this->sendViaBrevo($apiKey, $senderEmail, $senderName, $listId, $title, $htmlContent);
                break;
            case 'mailerlite':
                $sent = $this->sendViaMailerLite($apiKey, $senderEmail, $senderName, $listId, $title, $htmlContent);
                break;
            case 'mailchimp':
                $sent = $this->sendViaMailchimp($apiKey, $senderEmail, $senderName, $listId, $title, $htmlContent);
                break;
            case 'acumbamail':
                $sent = $this->sendViaAcumbamail($apiKey, $senderEmail, $senderName, $listId, $title, $htmlContent);
                break;
            case 'mailjet':
                $sent = $this->sendViaMailjet($apiKey, $apiSecret, $senderEmail, $senderName, $listId, $title, $htmlContent);
                break;
        }

        if ($sent) {
            $this->logDebug("ÉXITO: Campaña enviada correctamente para Artículo ID {$article->id}.");
            if ($showUiMessages) {
                $app->enqueueMessage(
                    $this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_SENT_SUCCESS', strtoupper($platform), $listId),
                    'message'
                );
            }
            return true;
        }

        $this->logDebug("FALLO: La plataforma {$platform} no confirmó el envío para Artículo ID {$article->id}.");
        if ($showUiMessages) {
            $app->enqueueMessage(
                $this->tr('PLG_CONTENT_AUTONEWSLETTER_MSG_SENT_ERROR', strtoupper($platform)),
                'error'
            );
        }
        return false;
    }

    private function getUnsubscribeTag($platform)
    {
        switch ($platform) {
            case 'mailerlite':
                return '{$unsubscribe}';
            case 'mailchimp':
                return '*|UNSUB|*';
            case 'acumbamail':
                return '*|UNSUBSCRIBE_URL|*';
            case 'mailjet':
                return '[[UNSUB_LINK_ES]]';
            case 'brevo':
            default:
                return '{{ unsubscribe }}';
        }
    }

    private function httpRequest($url, $method = 'POST', $headers = [], $body = null, $userPwd = null)
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }
        if ($userPwd !== null) {
            $opts[CURLOPT_USERPWD] = $userPwd;
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            $this->logDebug("Error cURL ({$url}): {$curlErr}");
        }

        return [$httpCode, $response];
    }

    private function sendViaBrevo($apiKey, $senderEmail, $senderName, $listId, $title, $htmlContent)
    {
        $headers = [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'content-type: application/json',
        ];
        $payload = [
            'name'        => 'Auto: ' . mb_substr($title, 0, 55) . ' (' . date('Y-m-d H:i') . ')',
            'subject'     => $title,
            'sender'      => ['name' => $senderName ?: $senderEmail, 'email' => $senderEmail],
            'type'        => 'classic',
            'htmlContent' => $htmlContent,
            'recipients'  => ['listIds' => [(int) $listId]],
        ];

        list($code, $resp) = $this->httpRequest('https://api.brevo.com/v3/emailCampaigns', 'POST', $headers, json_encode($payload));
        $this->logDebug("Brevo crear campaña -> HTTP {$code} | Respuesta: {$resp}");

        if ($code === 201) {
            $data = json_decode($resp, true);
            if (!empty($data['id'])) {
                $id = (int) $data['id'];
                list($sendCode, $sendResp) = $this->httpRequest("https://api.brevo.com/v3/emailCampaigns/{$id}/sendNow", 'POST', [
                    'accept: application/json',
                    'api-key: ' . $apiKey,
                ]);
                $this->logDebug("Brevo sendNow (ID {$id}) -> HTTP {$sendCode} | Respuesta: {$sendResp}");
                return ($sendCode >= 200 && $sendCode < 300);
            }
        }
        return false;
    }

    private function sendViaMailerLite($apiKey, $senderEmail, $senderName, $groupId, $title, $htmlContent)
    {
        $headers = [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        $payload = [
            'name'   => 'Auto: ' . mb_substr($title, 0, 55) . ' (' . date('Y-m-d H:i') . ')',
            'type'   => 'regular',
            'emails' => [[
                'subject'   => $title,
                'from_name' => $senderName ?: $senderEmail,
                'from'      => $senderEmail,
                'content'   => $htmlContent,
            ]],
            'groups' => [(string) $groupId],
        ];

        list($code, $resp) = $this->httpRequest('https://connect.mailerlite.com/api/campaigns', 'POST', $headers, json_encode($payload));
        $this->logDebug("MailerLite crear campaña -> HTTP {$code} | Respuesta: {$resp}");

        if ($code === 200 || $code === 201) {
            $data = json_decode($resp, true);
            $campaignId = $data['data']['id'] ?? null;
            if ($campaignId) {
                $schedulePayload = json_encode(['delivery' => 'instant']);
                list($sendCode, $sendResp) = $this->httpRequest("https://connect.mailerlite.com/api/campaigns/{$campaignId}/schedule", 'POST', $headers, $schedulePayload);
                $this->logDebug("MailerLite schedule -> HTTP {$sendCode} | Respuesta: {$sendResp}");
                return ($sendCode >= 200 && $sendCode < 300);
            }
        }
        return false;
    }

    private function sendViaMailchimp($apiKey, $senderEmail, $senderName, $audienceId, $title, $htmlContent)
    {
        $parts = explode('-', $apiKey);
        if (count($parts) < 2) {
            $this->logDebug("Mailchimp: La API Key no contiene el prefijo de servidor (-usX).");
            return false;
        }
        $dc = trim(end($parts));
        $baseUrl = "https://{$dc}.api.mailchimp.com/3.0";
        $headers = ['Content-Type: application/json'];

        $payload = [
            'type'       => 'regular',
            'recipients' => ['list_id' => $audienceId],
            'settings'   => [
                'subject_line' => $title,
                'title'        => 'Auto: ' . mb_substr($title, 0, 55),
                'from_name'    => $senderName ?: $senderEmail,
                'reply_to'     => $senderEmail,
            ],
        ];

        list($code, $resp) = $this->httpRequest("{$baseUrl}/campaigns", 'POST', $headers, json_encode($payload), "anystring:{$apiKey}");
        $this->logDebug("Mailchimp crear campaña -> HTTP {$code} | Respuesta: {$resp}");

        if ($code === 200 || $code === 201) {
            $data = json_decode($resp, true);
            $campaignId = $data['id'] ?? null;
            if ($campaignId) {
                list($contentCode) = $this->httpRequest("{$baseUrl}/campaigns/{$campaignId}/content", 'PUT', $headers, json_encode(['html' => $htmlContent]), "anystring:{$apiKey}");
                if ($contentCode >= 200 && $contentCode < 300) {
                    list($sendCode, $sendResp) = $this->httpRequest("{$baseUrl}/campaigns/{$campaignId}/actions/send", 'POST', $headers, null, "anystring:{$apiKey}");
                    $this->logDebug("Mailchimp send -> HTTP {$sendCode} | Respuesta: {$sendResp}");
                    return ($sendCode >= 200 && $sendCode < 300);
                }
            }
        }
        return false;
    }

    private function sendViaAcumbamail($authToken, $senderEmail, $senderName, $listId, $title, $htmlContent)
    {
        $postFields = http_build_query([
            'auth_token' => $authToken,
            'name'       => 'Auto: ' . mb_substr($title, 0, 55),
            'from_name'  => $senderName ?: $senderEmail,
            'from_email' => $senderEmail,
            'subject'    => $title,
            'content'    => $htmlContent,
            'list'       => $listId,
        ]);

        list($code, $resp) = $this->httpRequest(
            'https://acumbamail.com/api/1/createCampaign/',
            'POST',
            ['Content-Type: application/x-www-form-urlencoded'],
            $postFields
        );
        $this->logDebug("Acumbamail createCampaign -> HTTP {$code} | Respuesta: {$resp}");

        return ($code >= 200 && $code < 300);
    }

    private function sendViaMailjet($apiKey, $apiSecret, $senderEmail, $senderName, $listId, $title, $htmlContent)
    {
        if (empty($apiSecret)) {
            $this->logDebug("Mailjet: Falta Secret Key.");
            return false;
        }
        $headers = ['Content-Type: application/json'];
        $auth = "{$apiKey}:{$apiSecret}";

        $draftPayload = [
            'Locale'         => 'es_ES',
            'Sender'         => $senderEmail,
            'SenderName'     => $senderName ?: $senderEmail,
            'SenderEmail'    => $senderEmail,
            'Subject'        => $title,
            'ContactsListID' => (int) $listId,
            'Title'          => 'Auto: ' . mb_substr($title, 0, 55),
        ];

        list($code, $resp) = $this->httpRequest('https://api.mailjet.com/v3/REST/campaigndraft', 'POST', $headers, json_encode($draftPayload), $auth);
        $this->logDebug("Mailjet draft -> HTTP {$code} | Respuesta: {$resp}");

        if ($code === 200 || $code === 201) {
            $data = json_decode($resp, true);
            $draftId = $data['Data'][0]['ID'] ?? null;
            if ($draftId) {
                list($contentCode) = $this->httpRequest("https://api.mailjet.com/v3/REST/campaigndraft/{$draftId}/detailcontent", 'POST', $headers, json_encode(['Html-part' => $htmlContent]), $auth);
                if ($contentCode >= 200 && $contentCode < 300) {
                    list($sendCode, $sendResp) = $this->httpRequest("https://api.mailjet.com/v3/REST/campaigndraft/{$draftId}/send", 'POST', $headers, null, $auth);
                    $this->logDebug("Mailjet send -> HTTP {$sendCode} | Respuesta: {$sendResp}");
                    return ($sendCode >= 200 && $sendCode < 300);
                }
            }
        }
        return false;
    }
}
