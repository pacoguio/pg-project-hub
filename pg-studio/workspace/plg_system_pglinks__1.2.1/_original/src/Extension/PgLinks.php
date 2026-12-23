<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pglinks
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Plugin\System\PgLinks\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\Model\PrepareDataEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Joomla\Event\SubscriberInterface;
use PacoGuio\Plugin\System\PgLinks\Helper\LinksRegistryHelper;

/**
 * Plugin de sistema privado para centralizar y gestionar individualmente las URLs de extensiones pg_*.
 *
 * @since  1.0.0
 */
final class PgLinks extends CMSPlugin implements SubscriberInterface
{
    /**
     * Carga automática del archivo de idioma del plugin.
     *
     * @var    boolean
     * @since  1.0.0
     */
    protected $autoloadLanguage = true;

    /**
     * Almacena temporalmente el identificador de la extensión pg_* cuyo formulario está abierto.
     *
     * @var    string|null
     * @since  1.2.0
     */
    private static ?string $activeFormExtension = null;

    /**
     * Constructor.
     *
     * @param   DispatcherInterface  $dispatcher  El despachador de eventos.
     * @param   array                $config      Configuración del plugin.
     *
     * @since   1.0.0
     */
    public function __construct(DispatcherInterface $dispatcher, array $config = [])
    {
        parent::__construct($dispatcher, $config);
    }

    /**
     * Devuelve los eventos de Joomla a los que se suscribe este plugin.
     *
     * @return  array<string, string>
     *
     * @since   1.0.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm' => 'onContentPrepareForm',
            'onContentPrepareData' => 'onContentPrepareData',
            'onBeforeCompileHead'  => 'onBeforeCompileHead',
            'onAfterRender'        => 'onAfterRender',
            'onAjaxPglinks'        => 'onAjaxPglinks',
        ];
    }

    /**
     * Devuelve el identificador técnico de la extensión pg_* cuyo formulario se está editando actualmente.
     *
     * @return  string|null
     *
     * @since   1.2.0
     */
    public static function getActiveFormExtension(): ?string
    {
        return self::$activeFormExtension;
    }

    /**
     * Inyecta la pestaña «PG Links» en las pantallas de opciones/edición de cualquier extensión pg_* instalada.
     *
     * @param   PrepareFormEvent  $event  Evento de preparación de formulario.
     *
     * @return  void
     *
     * @since   1.2.0
     */
    public function onContentPrepareForm(PrepareFormEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator') || !(int) $this->params->get('inject_extension_tab', 1)) {
            return;
        }

        $user = $app->getIdentity();

        if (!$user || !$user->authorise('core.admin')) {
            return;
        }

        $form = $event->getForm();
        $data = $event->getData();

        $targetElement = $this->resolveFormPgExtension($form, $data);

        if ($targetElement === null) {
            return;
        }

        self::$activeFormExtension = $targetElement;

        $xmlPath = JPATH_PLUGINS . '/system/pglinks/forms/extension_tab.xml';

        if (is_file($xmlPath)) {
            $form->loadFile($xmlPath, false);
        }

        // Si el usuario acaba de pulsar Guardar o Aplicar en la extensión pg_*, persistimos los enlaces en PG Links
        $this->captureSubmittedExtensionTab($targetElement);
    }

    /**
     * Precarga los valores actuales de PG Links dentro de la pestaña inyectada de la extensión pg_*.
     *
     * @param   PrepareDataEvent  $event  Evento de carga de datos del formulario.
     *
     * @return  void
     *
     * @since   1.2.0
     */
    public function onContentPrepareData(PrepareDataEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator') || !(int) $this->params->get('inject_extension_tab', 1)) {
            return;
        }

        $user = $app->getIdentity();

        if (!$user || !$user->authorise('core.admin')) {
            return;
        }

        $context = $event->getContext();
        $data    = $event->getData();

        $targetElement = $this->resolveContextPgExtension($context, $data);

        if ($targetElement === null) {
            return;
        }

        $rules = LinksRegistryHelper::getMergedRules($this->params);
        $rule  = $rules[$targetElement] ?? LinksRegistryHelper::buildFallbackRule($targetElement, $this->params);

        $payload = [
            'website_url'    => $rule['website_url'] ?? '',
            'docs_url'       => $rule['docs_url'] ?? '',
            'article_url'    => $rule['article_url'] ?? '',
            'demo_url'       => $rule['demo_url'] ?? '',
            'download_url'   => $rule['download_url'] ?? '',
            'custom_aliases' => $rule['custom_aliases'] ?? '',
        ];

        if (\is_object($data)) {
            $data->pglinks_override = $payload;
        } elseif (\is_array($data)) {
            $data['pglinks_override'] = $payload;
        }
    }

    /**
     * Carga los assets CSS/JS mediante WebAssetManager en la configuración de PG Links y en las pantallas pg_*.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    public function onBeforeCompileHead(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            return;
        }

        $user = $app->getIdentity();

        if (!$user || !$user->authorise('core.admin')) {
            return;
        }

        $input      = $app->getInput();
        $isOwnView  = ($input->getCmd('option') === 'com_plugins' && $input->getCmd('view') === 'plugin');
        $isPgScreen = ($this->detectCurrentPgExtension() !== null || self::$activeFormExtension !== null);

        if (!$isOwnView && !$isPgScreen) {
            return;
        }

        $wa = $app->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('plg_system_pglinks');
        $wa->useStyle('plg_system_pglinks.admin');

        if ($isOwnView) {
            $wa->useScript('plg_system_pglinks.admin.sync');
        }
    }

    /**
     * Endpoint AJAX exclusivo para Super Usuarios: sincroniza, exporta, verifica estado HTTP o repara URLs rotas/vacías.
     *
     * @param   AjaxEvent  $event  Evento AJAX de Joomla.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    public function onAjaxPglinks(AjaxEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $user = $app->getIdentity();

        if (!$user || !$user->authorise('core.admin')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        if (!Session::checkToken('request')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $input  = $app->getInput();
        $action = $input->getCmd('pgaction', 'sync');

        if ($action === 'export') {
            $event->addResult([
                'success' => true,
                'json'    => LinksRegistryHelper::exportMasterJson($this->params),
            ]);

            return;
        }

        if ($action === 'check_url') {
            $targetUrl = trim((string) $input->getString('url', ''));
            $event->addResult(LinksRegistryHelper::checkUrlHealth($targetUrl));

            return;
        }

        if ($action === 'repair_url') {
            $element   = strtolower(trim((string) $input->getCmd('element', '')));
            $fieldKey  = trim((string) $input->getCmd('field_key', ''));
            $brokenUrl = trim((string) $input->getString('broken_url', ''));
            $targetUrl = trim((string) $input->getString('target_url', ''));

            $event->addResult(
                LinksRegistryHelper::repairExtensionLink(
                    $this->params,
                    $element,
                    $fieldKey,
                    $brokenUrl,
                    $targetUrl
                )
            );

            return;
        }

        $remoteUrl = trim((string) $this->params->get('remote_url', ''));

        if ($remoteUrl === '') {
            $event->addResult([
                'success' => false,
                'message' => Text::_('PLG_SYSTEM_PGLINKS_SYNC_ERROR_EMPTY_URL'),
            ]);

            return;
        }

        $result = LinksRegistryHelper::syncRemoteJson($remoteUrl, true);
        $event->addResult($result);
    }

    /**
     * Sustituye dinámicamente los enlaces oficiales de extensiones pg_* e inyecta acceso directo en barras/paneles.
     *
     * @return  void
     *
     * @since   1.0.0
     */
    public function onAfterRender(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            return;
        }

        $document = $app->getDocument();

        if ($document->getType() !== 'html') {
            return;
        }

        $targetExtension = $this->detectCurrentPgExtension();

        if ($targetExtension === null) {
            return;
        }

        $body = $app->getBody();

        if ($body === '') {
            return;
        }

        $updatedBody = $body;

        if ((int) $this->params->get('enable_override', 1) === 1) {
            $rules = LinksRegistryHelper::getMergedRules($this->params);

            if (isset($rules[$targetExtension])) {
                $rule = $rules[$targetExtension];
            } elseif ((int) $this->params->get('auto_discover_pg', 1) === 1) {
                $rule = LinksRegistryHelper::buildFallbackRule($targetExtension, $this->params);
            } else {
                $rule = null;
            }

            if ($rule !== null) {
                $updatedBody = $this->rewriteExtensionAnchors($updatedBody, $targetExtension, $rule);
            }
        }

        // Inyectar botón de acceso directo a PG Links en la barra de herramientas de componentes com_pg*
        if ((int) $this->params->get('inject_extension_tab', 1) === 1 && str_starts_with($targetExtension, 'com_pg')) {
            $user = $app->getIdentity();

            if ($user && $user->authorise('core.admin')) {
                $updatedBody = $this->injectToolbarShortcut($updatedBody, $targetExtension);
            }
        }

        if ($updatedBody !== $body) {
            $app->setBody($updatedBody);
        }
    }

    /**
     * Captura y guarda los campos de la pestaña «PG Links» cuando se guarda el formulario de una extensión pg_*.
     *
     * @param   string  $targetElement  Identificador técnico de la extensión (ej. com_pgreplacer).
     *
     * @return  void
     *
     * @since   1.2.0
     */
    private function captureSubmittedExtensionTab(string $targetElement): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();

        if (strtoupper($input->getMethod()) !== 'POST') {
            return;
        }

        $jform = $input->post->get('jform', [], 'array');

        if (!\is_array($jform) || !isset($jform['pglinks_override']) || !\is_array($jform['pglinks_override'])) {
            return;
        }

        if (!Session::checkToken('post')) {
            return;
        }

        LinksRegistryHelper::saveSingleExtensionRule($this->params, $targetElement, $jform['pglinks_override']);
    }

    /**
     * Identifica si un Form de Joomla corresponde a las opciones de un componente, plugin o módulo pg_*.
     *
     * @param   Form   $form  Objeto Form.
     * @param   mixed  $data  Datos asociados al formulario.
     *
     * @return  string|null
     *
     * @since   1.2.0
     */
    private function resolveFormPgExtension(Form $form, mixed $data): ?string
    {
        $formName = $form->getName();

        // 1. Opciones globales de un componente (com_config.component)
        if ($formName === 'com_config.component') {
            $component = strtolower($this->getApplication()->getInput()->getCmd('component', ''));

            return str_starts_with($component, 'com_pg') ? $component : null;
        }

        // 2. Edición de un plugin (com_plugins.plugin)
        if ($formName === 'com_plugins.plugin') {
            $folder  = '';
            $element = '';

            if (\is_object($data)) {
                $folder  = strtolower((string) ($data->folder ?? ''));
                $element = strtolower((string) ($data->element ?? ''));
            } elseif (\is_array($data)) {
                $folder  = strtolower((string) ($data['folder'] ?? ''));
                $element = strtolower((string) ($data['element'] ?? ''));
            }

            if ($element === '') {
                $extId = $this->getApplication()->getInput()->getInt('extension_id', 0);

                if ($extId > 0) {
                    return $this->resolveExtensionElementById($extId);
                }

                return null;
            }

            $full = 'plg_' . $folder . '_' . $element;

            if ($full === 'plg_system_pglinks') {
                return null;
            }

            return (str_starts_with($element, 'pg') || str_starts_with($full, 'plg_system_pg')) ? $full : null;
        }

        // 3. Edición de un módulo (com_modules.module)
        if ($formName === 'com_modules.module') {
            $module = '';

            if (\is_object($data)) {
                $module = strtolower((string) ($data->module ?? ''));
            } elseif (\is_array($data)) {
                $module = strtolower((string) ($data['module'] ?? ''));
            }

            if ($module === '') {
                $modId = $this->getApplication()->getInput()->getInt('id', 0);

                if ($modId > 0) {
                    return $this->resolveModuleElementById($modId);
                }

                return null;
            }

            return str_starts_with($module, 'mod_pg') ? $module : null;
        }

        return null;
    }

    /**
     * Identifica la extensión pg_* a partir del contexto y datos en onContentPrepareData.
     *
     * @param   string  $context  Contexto de Joomla.
     * @param   mixed   $data     Datos del modelo.
     *
     * @return  string|null
     *
     * @since   1.2.0
     */
    private function resolveContextPgExtension(string $context, mixed $data): ?string
    {
        if ($context === 'com_config.component') {
            $component = strtolower($this->getApplication()->getInput()->getCmd('component', ''));

            return str_starts_with($component, 'com_pg') ? $component : null;
        }

        if ($context === 'com_plugins.plugin') {
            $folder  = \is_object($data) ? strtolower((string) ($data->folder ?? '')) : strtolower((string) ($data['folder'] ?? ''));
            $element = \is_object($data) ? strtolower((string) ($data->element ?? '')) : strtolower((string) ($data['element'] ?? ''));

            if ($element === '') {
                return null;
            }

            $full = 'plg_' . $folder . '_' . $element;

            if ($full === 'plg_system_pglinks') {
                return null;
            }

            return (str_starts_with($element, 'pg') || str_starts_with($full, 'plg_system_pg')) ? $full : null;
        }

        if ($context === 'com_modules.module') {
            $module = \is_object($data) ? strtolower((string) ($data->module ?? '')) : strtolower((string) ($data['module'] ?? ''));

            return str_starts_with($module, 'mod_pg') ? $module : null;
        }

        return null;
    }

    /**
     * Inyecta un botón de acceso directo a las opciones/enlaces de PG Links en la barra superior de componentes com_pg*.
     *
     * @param   string  $html             HTML renderizado.
     * @param   string  $extensionElement Identificador técnico (ej. com_pgreplacer).
     *
     * @return  string
     *
     * @since   1.2.0
     */
    private function injectToolbarShortcut(string $html, string $extensionElement): string
    {
        if (str_contains($html, 'pg-links-toolbar-shortcut')) {
            return $html;
        }

        // Si el componente tiene Opciones globales (config.xml), apuntamos ahí; si no, abrimos PG Links directamente
        $hasConfig = is_file(JPATH_ADMINISTRATOR . '/components/' . $extensionElement . '/config.xml');
        $targetUrl = $hasConfig
            ? Route::_('index.php?option=com_config&view=component&component=' . $extensionElement, false)
            : LinksRegistryHelper::getOwnPluginEditUrl();

        $escUrl  = htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8');
        $btnText = htmlspecialchars(Text::_('PLG_SYSTEM_PGLINKS_SHORTCUT_BTN'), ENT_QUOTES, 'UTF-8');

        $buttonHtml = '<joomla-toolbar-button class="pg-links-toolbar-shortcut">'
            . '<a href="' . $escUrl . '" class="btn btn-sm btn-outline-info" data-pglinks-ignore="1">'
            . '<span class="icon-link" aria-hidden="true"></span> ' . $btnText
            . '</a></joomla-toolbar-button>';

        // Compatible con <joomla-toolbar id="toolbar"> (Joomla 5/6 Atum) y <div id="toolbar">
        $count   = 0;
        $updated = preg_replace(
            '/(<(?:joomla-toolbar|div)\b[^>]*\bid=(["\'])toolbar\2[^>]*>)/i',
            '$1' . $buttonHtml,
            $html,
            1,
            $count
        );

        if ($count > 0 && $updated !== null) {
            return $updated;
        }

        // Respaldo: si la vista no renderiza #toolbar, lo insertamos al inicio de <main>
        $fallbackBanner = '<div class="pg-links-toolbar-shortcut mb-3">'
            . '<a href="' . $escUrl . '" class="btn btn-sm btn-outline-info" data-pglinks-ignore="1">'
            . '<span class="icon-link" aria-hidden="true"></span> ' . $btnText
            . '</a></div>';

        $updatedMain = preg_replace(
            '/(<main\b[^>]*>)/i',
            '$1' . $fallbackBanner,
            $html,
            1
        );

        return $updatedMain ?? $html;
    }

    /**
     * Detecta si la pantalla actual del backend corresponde a una extensión pg_*.
     *
     * @return  string|null
     *
     * @since   1.0.0
     */
    private function detectCurrentPgExtension(): ?string
    {
        $input  = $this->getApplication()->getInput();
        $option = strtolower($input->getCmd('option', ''));

        if (str_starts_with($option, 'com_pg')) {
            return $option;
        }

        if ($option === 'com_plugins' && $input->getCmd('view') === 'plugin') {
            $extensionId = $input->getInt('extension_id', 0);

            if ($extensionId > 0) {
                return $this->resolveExtensionElementById($extensionId);
            }
        }

        if ($option === 'com_modules' && $input->getCmd('view') === 'module') {
            $moduleId = $input->getInt('id', 0);

            if ($moduleId > 0) {
                return $this->resolveModuleElementById($moduleId);
            }
        }

        if ($option === 'com_config' && $input->getCmd('view') === 'component') {
            $component = strtolower($input->getCmd('component', ''));

            if (str_starts_with($component, 'com_pg')) {
                return $component;
            }
        }

        return null;
    }

    /**
     * Obtiene el identificador técnico (ej. plg_system_pg_clearcache) desde #__extensions.
     *
     * @param   int  $extensionId  ID de la extensión.
     *
     * @return  string|null
     *
     * @since   1.0.0
     */
    private function resolveExtensionElementById(int $extensionId): ?string
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['type', 'folder', 'element']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('extension_id') . ' = :id')
            ->bind(':id', $extensionId, ParameterType::INTEGER);

        $row = $db->setQuery($query)->loadObject();

        if (!$row) {
            return null;
        }

        $element = strtolower((string) $row->element);

        if ($row->type === 'plugin') {
            $full = 'plg_' . strtolower((string) $row->folder) . '_' . $element;

            if ($full === 'plg_system_pglinks') {
                return null;
            }

            return (str_starts_with($element, 'pg') || str_starts_with($full, 'plg_system_pg')) ? $full : null;
        }

        return str_starts_with($element, 'com_pg') ? $element : null;
    }

    /**
     * Obtiene el identificador técnico del módulo (ej. mod_pg_...) desde #__modules.
     *
     * @param   int  $moduleId  ID de instancia del módulo.
     *
     * @return  string|null
     *
     * @since   1.0.0
     */
    private function resolveModuleElementById(int $moduleId): ?string
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('module'))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $moduleId, ParameterType::INTEGER);

        $module = strtolower((string) $db->setQuery($query)->loadResult());

        return str_starts_with($module, 'mod_pg') ? $module : null;
    }

    /**
     * Reemplaza de forma segura los atributos href en enlaces <a> dentro de la vista administrativa.
     *
     * @param   string                $html             HTML renderizado.
     * @param   string                $extensionElement Identificador técnico de la extensión.
     * @param   array<string, string> $rule             Mapa de URLs personalizadas.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    private function rewriteExtensionAnchors(string $html, string $extensionElement, array $rule): string
    {
        $slug = LinksRegistryHelper::buildSlugFromElement($extensionElement);

        return (string) preg_replace_callback(
            '/<a\b([^>]*?)\bhref=(["\'])(https?:\/\/[^"\']+)\2([^>]*)>/i',
            static function (array $matches) use ($rule, $slug): string {
                $beforeHref = $matches[1];
                $quote      = $matches[2];
                $url        = html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $afterHref  = $matches[4];

                if (str_contains($beforeHref . $afterHref, 'data-pglinks-ignore')) {
                    return $matches[0];
                }

                $newUrl = LinksRegistryHelper::resolveReplacementUrl($url, $rule, $slug);

                if ($newUrl === null || $newUrl === $url) {
                    return $matches[0];
                }

                $escapedUrl = htmlspecialchars($newUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return '<a' . $beforeHref . 'href=' . $quote . $escapedUrl . $quote . $afterHref . '>';
            },
            $html
        );
    }
}
