<?php

declare(strict_types=1);

namespace PacoGuio\Plugin\Captcha\PgShield\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Captcha\CaptchaSetupEvent;
use Joomla\CMS\Event\Captcha\CheckAnswerEvent;
use Joomla\CMS\Event\Captcha\DisplayEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\Event\SubscriberInterface;

final class PgShield extends CMSPlugin implements SubscriberInterface
{
    /**
     * Carga automática de archivos de idioma del plugin.
     */
    protected $autoloadLanguage = true;

    /**
     * Suscripción explícita a los eventos modernos de Joomla 6.
     * Escucha tanto onAjaxPgshield (CamelCase estándar de com_ajax) como onAjaxPg_shield.
     *
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onInit'          => 'onInit',
            'onDisplay'       => 'onDisplay',
            'onCheckAnswer'   => 'onCheckAnswer',
            'onAjaxPgshield'  => 'onAjaxPgShield',
            'onAjaxPg_shield' => 'onAjaxPgShield',
        ];
    }

    /**
     * Inicializa los activos mediante WebAssetManager.
     */
    public function onInit(CaptchaSetupEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $document = $app->getDocument();
        $wa       = $document->getWebAssetManager();
        $registry = $wa->getRegistry();

        $registry->addExtensionRegistryFile('plg_captcha_pg_shield');
        $wa->useStyle('plg_captcha_pg_shield.style');

        if ((int) $this->params->get('enable_altcha', 1) === 1) {
            $wa->useScript('plg_captcha_pg_shield.altcha');
            $wa->useScript('plg_captcha_pg_shield.script');
        }
    }

    /**
     * Renderiza el HTML semántico del escudo (Honeypot + Token Tiempo + Widget ALTCHA).
     */
    public function onDisplay(DisplayEvent $event): void
    {
        $name  = $event->getName() ?: 'pg_shield';
        $id    = $event->getId() ?: 'pg_shield_' . bin2hex(random_bytes(4));
        $class = $event->getClass();

        $enableHoneypot  = (int) $this->params->get('enable_honeypot', 1) === 1;
        $enableTimecheck = (int) $this->params->get('enable_timecheck', 1) === 1;
        $enableAltcha    = (int) $this->params->get('enable_altcha', 1) === 1;
        $altchaMode      = (string) $this->params->get('altcha_mode', 'invisible');

        $html   = [];
        $html[] = '<div id="' . $this->escapeAttr($id) . '" class="pg-shield-wrapper ' . $this->escapeAttr($class) . '" data-pg-shield>';

        // Capa 1A: Honeypot accesible pero invisible visualmente (sin display:none)
        if ($enableHoneypot) {
            $hpFieldName = 'pg_hp_website_' . substr($this->getSecretKey(), 0, 6);
            $html[]      = '<div class="pg-shield-hp" aria-hidden="true">';
            $html[]      = '<label for="' . $this->escapeAttr($id . '_hp') . '">' . Text::_('PLG_CAPTCHA_PG_SHIELD_HONEYPOT_LABEL') . '</label>';
            $html[]      = '<input type="text" name="' . $this->escapeAttr($hpFieldName) . '" id="' . $this->escapeAttr($id . '_hp') . '" value="" tabindex="-1" autocomplete="new-password">';
            $html[]      = '</div>';
        }

        // Capa 1B: Token HMAC de control temporal
        if ($enableTimecheck) {
            $timeToken = $this->createTimeToken();
            $html[]    = '<input type="hidden" name="pg_shield_ts" value="' . $this->escapeAttr($timeToken) . '">';
        }

        // Capa 2: Widget ALTCHA autoalojado con URL AJAX para compatibilidad con Page Cache
        if ($enableAltcha) {
            $challengeUrl = Route::_('index.php?option=com_ajax&plugin=pg_shield&group=captcha&format=json', false);
            $autoAttr     = $altchaMode === 'invisible' ? ' auto="onsubmit" hidefooter hidelogo' : ' hidefooter';
            $modeClass    = $altchaMode === 'invisible' ? 'pg-shield-altcha--invisible' : 'pg-shield-altcha--visible';

            $stringsJson = json_encode([
                'label'     => Text::_('PLG_CAPTCHA_PG_SHIELD_ALTCHA_LABEL'),
                'verifying' => Text::_('PLG_CAPTCHA_PG_SHIELD_ALTCHA_VERIFYING'),
                'verified'  => Text::_('PLG_CAPTCHA_PG_SHIELD_ALTCHA_VERIFIED'),
                'error'     => Text::_('PLG_CAPTCHA_PG_SHIELD_ALTCHA_ERROR'),
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT);

            $html[] = '<div class="pg-shield-altcha ' . $modeClass . '">';
            $html[] = '<altcha-widget'
                . ' name="' . $this->escapeAttr($name) . '"'
                . ' challengeurl="' . $this->escapeAttr($challengeUrl) . '"'
                . $autoAttr
                . ' strings=\'' . $stringsJson . '\''
                . '></altcha-widget>';
            $html[] = '</div>';
        } else {
            // Campo dummy cuando ALTCHA está desactivado y solo se usan Honeypot/Tiempo
            $html[] = '<input type="hidden" name="' . $this->escapeAttr($name) . '" value="pg_shield_active">';
        }

        $html[] = '</div>';

        $event->addResult(implode("\n", $html));
    }

    /**
     * Valida todas las capas activas al recibir el envío del formulario.
     */
    public function onCheckAnswer(CheckAnswerEvent $event): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();

        $enableHoneypot  = (int) $this->params->get('enable_honeypot', 1) === 1;
        $enableTimecheck = (int) $this->params->get('enable_timecheck', 1) === 1;
        $enableAltcha    = (int) $this->params->get('enable_altcha', 1) === 1;

        // 1. Verificación de Honeypot
        if ($enableHoneypot) {
            $hpFieldName = 'pg_hp_website_' . substr($this->getSecretKey(), 0, 6);
            $hpValue     = $input->post->getString($hpFieldName, '');

            if ($hpValue !== '') {
                $this->failValidation($event, 'PLG_CAPTCHA_PG_SHIELD_ERROR_SPAM_DETECTED');
                return;
            }
        }

        // 2. Verificación de Tiempo mínimo y caducidad
        if ($enableTimecheck) {
            $tsToken = $input->post->getString('pg_shield_ts', '');

            if (!$this->verifyTimeToken($tsToken)) {
                $this->failValidation($event, 'PLG_CAPTCHA_PG_SHIELD_ERROR_TIME_INVALID');
                return;
            }
        }

        // 3. Verificación criptográfica ALTCHA Proof-of-Work
        if ($enableAltcha) {
            $payload = (string) $event->getCode();

            if ($payload === '') {
                $payload = $input->post->getBase64('altcha', '');
            }

            if ($payload === '' || !$this->verifyAltchaPayload($payload)) {
                $this->failValidation($event, 'PLG_CAPTCHA_PG_SHIELD_ERROR_POW_FAILED');
                return;
            }
        }

        $event->addResult(true);
    }

    /**
     * Endpoint AJAX nativo para entregar retos frescos incluso con Page Cache activo.
     * URL: index.php?option=com_ajax&plugin=pg_shield&group=captcha&format=json
     */
    public function onAjaxPgShield(AjaxEvent $event): void
    {
        $app = $this->getApplication();

        // Evitar que Nginx/CDN o el navegador cacheen la respuesta del reto
        $app->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);
        $app->setHeader('Pragma', 'no-cache', true);

        $challenge = $this->generateAltchaChallenge();

        // El Web Component <altcha-widget> espera el JSON raíz directo con algorithm, challenge, salt, signature.
        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        echo json_encode($challenge, JSON_THROW_ON_ERROR);

        $app->close();
    }

    /**
     * Genera un reto ALTCHA v1 compatible (SHA-256 + HMAC).
     *
     * @return array{algorithm: string, challenge: string, maxnumber: int, salt: string, signature: string}
     */
    private function generateAltchaChallenge(): array
    {
        $maxNumber = max(5000, min(500000, (int) $this->params->get('altcha_maxnumber', 50000)));
        $expires   = time() + 600; // Reto válido durante 10 minutos
        $salt      = bin2hex(random_bytes(12)) . '?expires=' . $expires;
        $number    = random_int(1000, $maxNumber);

        $challenge = hash('sha256', $salt . $number);
        $signature = hash_hmac('sha256', $challenge, $this->getSecretKey());

        return [
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'maxnumber' => $maxNumber,
            'salt'      => $salt,
            'signature' => $signature,
        ];
    }

    /**
     * Verifica la solución Proof-of-Work enviada por el navegador del usuario.
     */
    private function verifyAltchaPayload(string $base64Payload): bool
    {
        $decoded = base64_decode($base64Payload, true);

        if ($decoded === false) {
            return false;
        }

        try {
            $data = json_decode($decoded, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        if (!\is_array($data)) {
            return false;
        }

        $algorithm = (string) ($data['algorithm'] ?? '');
        $challenge = (string) ($data['challenge'] ?? '');
        $number    = $data['number'] ?? null;
        $salt      = (string) ($data['salt'] ?? '');
        $signature = (string) ($data['signature'] ?? '');

        if ($algorithm !== 'SHA-256' || $challenge === '' || $salt === '' || $signature === '' || !\is_int($number)) {
            return false;
        }

        // 1. Verificar firma HMAC del servidor (evita retos falsificados)
        $expectedSignature = hash_hmac('sha256', $challenge, $this->getSecretKey());

        if (!hash_equals($expectedSignature, $signature)) {
            return false;
        }

        // 2. Verificar caducidad incrustada en el salt
        if (preg_match('/\?expires=(\d+)$/', $salt, $matches) === 1) {
            $expires = (int) $matches[1];

            if (time() > $expires) {
                return false;
            }
        } else {
            return false;
        }

        // 3. Verificar la prueba de trabajo SHA-256(salt + number) === challenge
        $computedChallenge = hash('sha256', $salt . $number);

        return hash_equals($challenge, $computedChallenge);
    }

    /**
     * Genera un token temporal firmado con HMAC-SHA256.
     */
    private function createTimeToken(): string
    {
        $timestamp = (string) time();
        $nonce     = bin2hex(random_bytes(8));
        $payload   = $timestamp . '.' . $nonce;
        $signature = hash_hmac('sha256', $payload, $this->getSecretKey());

        return base64_encode($payload . '.' . $signature);
    }

    /**
     * Valida la integridad y ventana temporal del token enviado.
     */
    private function verifyTimeToken(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $decoded = base64_decode($token, true);

        if ($decoded === false) {
            return false;
        }

        $parts = explode('.', $decoded);

        if (\count($parts) !== 3) {
            return false;
        }

        [$timestampStr, $nonce, $signature] = $parts;

        if (!ctype_digit($timestampStr) || $nonce === '' || $signature === '') {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $timestampStr . '.' . $nonce, $this->getSecretKey());

        if (!hash_equals($expectedSignature, $signature)) {
            return false;
        }

        $createdAt  = (int) $timestampStr;
        $elapsed    = time() - $createdAt;
        $minSeconds = max(1, (int) $this->params->get('min_seconds', 3));
        $maxSeconds = max(300, (int) $this->params->get('max_seconds', 7200));

        return $elapsed >= $minSeconds && $elapsed <= $maxSeconds;
    }

    /**
     * Registra el fallo de validación en el evento de Joomla y devuelve mensaje limpio.
     */
    private function failValidation(CheckAnswerEvent $event, string $defaultLangKey): void
    {
        $customError = trim((string) $this->params->get('custom_error_message', ''));
        $message     = $customError !== '' ? $customError : Text::_($defaultLangKey);

        $this->getApplication()->enqueueMessage($message, 'error');
        $event->addResult(false);
    }

    /**
     * Obtiene la clave secreta de configuración de Joomla derivada con contexto propio.
     */
    private function getSecretKey(): string
    {
        $siteSecret = (string) $this->getApplication()->get('secret', '');

        return hash_hmac('sha256', 'plg_captcha_pg_shield_v1', $siteSecret);
    }

    /**
     * Escapa atributos HTML de forma segura.
     */
    private function escapeAttr(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
