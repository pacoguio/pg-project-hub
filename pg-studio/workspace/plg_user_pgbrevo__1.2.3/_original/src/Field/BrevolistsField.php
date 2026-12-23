<?php
namespace PacoGuio\Plugin\User\PgBrevo\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\Registry\Registry;

class BrevolistsField extends ListField
{
    protected $type = 'Brevolists';

    protected function getInput(): string
    {
        $this->layout = 'joomla.form.field.list-fancy-select';
        return parent::getInput();
    }

    protected function getOptions(): array
    {
        $options = parent::getOptions();
        $apiKey  = $this->resolveApiKey();

        if ($apiKey === '') {
            $options[] = HTMLHelper::_('select.option', '', 'Pega tu clave API arriba y pulsa Guardar para cargar tus listas...', 'value', 'text', true);
            return $options;
        }

        $result = self::fetchBrevoListsDetailed($apiKey);

        if (!empty($result['error'])) {
            $options[] = HTMLHelper::_('select.option', '', 'Aviso de Brevo: ' . $result['error'], 'value', 'text', true);
            return $options;
        }

        if (empty($result['lists'])) {
            $options[] = HTMLHelper::_('select.option', '', 'Tu cuenta de Brevo aún no tiene listas creadas.', 'value', 'text', true);
            return $options;
        }

        foreach ($result['lists'] as $id => $label) {
            $options[] = HTMLHelper::_('select.option', (string) $id, $label);
        }

        return $options;
    }

    private function resolveApiKey(): string
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('user'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pgbrevo'));
            $db->setQuery($query);
            $rawParams = (string) $db->loadResult();
            if ($rawParams !== '') {
                $reg = new Registry($rawParams);
                $dbKey = trim((string) $reg->get('api_key', ''));
                if ($dbKey !== '' && strpos($dbKey, '***') === false) {
                    return $dbKey;
                }
            }
        } catch (\Throwable $e) {
            // Fallback
        }

        if ($this->form) {
            $val = trim((string) $this->form->getValue('api_key', 'params'));
            if ($val !== '' && strpos($val, '***') === false) {
                return $val;
            }
        }

        return '';
    }

    public static function fetchBrevoListsDetailed(string $apiKey): array
    {
        static $cache = [];
        if (isset($cache[$apiKey])) {
            return $cache[$apiKey];
        }

        $lists = [];
        $error = '';

        try {
            $http = HttpFactory::getHttp();
            $response = $http->get(
                'https://api.brevo.com/v3/contacts/lists?limit=50&offset=0',
                [
                    'accept'     => 'application/json',
                    'api-key'    => $apiKey,
                    'user-agent' => 'Joomla-PGBrevo/1.2.3',
                ],
                10
            );

            $code = (int) $response->code;
            $data = json_decode((string) $response->body, true);

            if ($code === 200 && is_array($data)) {
                foreach ($data['lists'] ?? [] as $item) {
                    $id   = (int) ($item['id'] ?? 0);
                    $name = trim((string) ($item['name'] ?? ''));
                    if ($id > 0 && $name !== '') {
                        $lists[$id] = $name;
                    }
                }
            } else {
                $msg = $data['message'] ?? ('HTTP ' . $code);
                $error = 'No se pudieron leer las listas (' . $msg . ')';
            }
        } catch (\Throwable $e) {
            $error = 'Error de conexión: ' . $e->getMessage();
        }

        $cache[$apiKey] = ['lists' => $lists, 'error' => $error];
        return $cache[$apiKey];
    }

    public static function fetchCleanBrevoListNames(string $apiKey): array
    {
        $res = self::fetchBrevoListsDetailed($apiKey);
        return $res['lists'] ?? [];
    }
}
