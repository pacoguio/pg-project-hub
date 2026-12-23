<?php
namespace PacoGuio\Plugin\User\PgBrevo\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Event\Model\PrepareDataEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\User\AfterSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use PacoGuio\Plugin\User\PgBrevo\Field\BrevolistsField;

class PgBrevo extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onContentPrepareForm' => 'onContentPrepareForm',
            'onContentPrepareData' => 'onContentPrepareData',
            'onUserAfterSave'      => 'onUserAfterSave',
        ];
    }

    private function ensureLanguageLoaded(): void
    {
        $lang = $this->getApplication()->getLanguage();
        $lang->load('plg_user_pgbrevo', JPATH_ADMINISTRATOR);
        $lang->load('plg_user_pgbrevo', JPATH_PLUGINS . '/user/pgbrevo');
    }

    private function getOfferedLists(): array
    {
        $apiKey = trim((string) $this->params->get('api_key', ''));
        $selectedIds = array_filter(array_map('intval', (array) $this->params->get('selected_lists', [])));

        if ($apiKey === '' || empty($selectedIds)) {
            return [];
        }

        $allBrevoLists = BrevolistsField::fetchCleanBrevoListNames($apiKey);
        $offered = [];

        foreach ($selectedIds as $id) {
            if (isset($allBrevoLists[$id])) {
                $offered[$id] = $allBrevoLists[$id];
            }
        }

        return $offered;
    }

    public function onContentPrepareForm(PrepareFormEvent $event): void
    {
        $form = $event->getForm();
        if (!($form instanceof Form)) {
            return;
        }

        $name = $form->getName();
        $allowedForms = ['com_users.registration'];
        if ((int) $this->params->get('allow_profile_edit', 1) === 1) {
            $allowedForms[] = 'com_users.profile';
            $allowedForms[] = 'com_users.user';
        }

        if (!in_array($name, $allowedForms, true)) {
            return;
        }

        $this->ensureLanguageLoaded();

        $lists = $this->getOfferedLists();
        if (empty($lists)) {
            return;
        }

        $form->loadFile(JPATH_PLUGINS . '/user/pgbrevo/forms/brevo_lists.xml', false);

        // Aplicar etiqueta personalizada de sección si se definió en opciones (evitando constantes huérfanas)
        $sectionLabel = trim((string) $this->params->get('field_section_label', ''));
        if ($sectionLabel !== '') {
            $xml = $form->getXml();
            if ($xml) {
                $fieldsets = $xml->xpath('//fieldset[@name="pgbrevo_prefs"]');
                if (!empty($fieldsets[0])) {
                    $fieldsets[0]['label'] = $sectionLabel;
                }
            }
        }

        $fieldLabel = trim((string) $this->params->get('field_label', ''));
        if ($fieldLabel !== '') {
            $form->setFieldAttribute('lists', 'label', $fieldLabel, 'pgbrevo');
        } else {
            $form->setFieldAttribute('lists', 'label', Text::_('PLG_USER_PGBREVO_LISTS_LABEL'), 'pgbrevo');
        }

        $defaultCheckedIds = array_map('strval', array_filter(array_map('intval', (array) $this->params->get('default_selected_lists', []))));

        $field = $form->getField('lists', 'pgbrevo');
        if ($field) {
            foreach ($lists as $id => $title) {
                $field->addOption($title, ['value' => (string) $id]);
            }

            if ($name === 'com_users.registration' && !empty($defaultCheckedIds)) {
                $validDefaults = array_values(array_intersect($defaultCheckedIds, array_map('strval', array_keys($lists))));
                if (!empty($validDefaults)) {
                    $form->setValue('lists', 'pgbrevo', $validDefaults);
                }
            }
        }
    }

    public function onContentPrepareData(PrepareDataEvent $event): void
    {
        $context = $event->getContext();
        if (!in_array($context, ['com_users.profile', 'com_users.user'], true)) {
            return;
        }

        $data = $event->getData();
        if (!is_object($data) || empty($data->id)) {
            return;
        }

        $userId = (int) $data->id;
        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('profile_value'))
            ->from($db->quoteName('#__user_profiles'))
            ->where($db->quoteName('user_id') . ' = :uid')
            ->where($db->quoteName('profile_key') . ' = ' . $db->quote('pgbrevo.lists'))
            ->bind(':uid', $userId, ParameterType::INTEGER);

        $db->setQuery($query);
        $saved = $db->loadResult();

        if ($saved !== null) {
            $decoded = json_decode((string) $saved, true);
            if (!isset($data->pgbrevo)) {
                $data->pgbrevo = [];
            }
            $data->pgbrevo['lists'] = is_array($decoded) ? $decoded : [];
        }
    }

    public function onUserAfterSave(AfterSaveEvent $event): void
    {
        $user    = $event->getUser();
        $isNew   = $event->getIsNew();
        $success = $event->getSavingResult();

        if (!$success || empty($user['email']) || empty($user['id'])) {
            return;
        }

        $syncMode  = (string) $this->params->get('sync_mode', 'all_frontend');
        $isBlocked = !empty($user['block']);

        if ($syncMode === 'only_active' && $isBlocked) {
            return;
        }

        $userId          = (int) $user['id'];
        $offeredLists    = $this->getOfferedLists();
        $allOfferedIds   = array_keys($offeredLists);
        $defaultChecked  = array_filter(array_map('intval', (array) $this->params->get('default_selected_lists', [])));

        $hasSubmittedField = isset($user['pgbrevo']) && is_array($user['pgbrevo']);
        $selectedIds = [];

        if ($hasSubmittedField) {
            $rawSelected = $user['pgbrevo']['lists'] ?? [];
            if (is_array($rawSelected)) {
                $selectedIds = array_values(array_intersect($allOfferedIds, array_map('intval', $rawSelected)));
            }
            $this->saveUserListPrefs($userId, $selectedIds);
        } elseif ($isNew) {
            $selectedIds = array_values(array_intersect($allOfferedIds, $defaultChecked));
            $this->saveUserListPrefs($userId, $selectedIds);
        } else {
            return;
        }

        $defaultListId = (int) $this->params->get('default_list_id', 0);
        if ($defaultListId > 0 && !in_array($defaultListId, $selectedIds, true)) {
            $selectedIds[] = $defaultListId;
        }

        $unlinkIds = array_values(array_diff($allOfferedIds, $selectedIds));

        $apiKey = trim((string) $this->params->get('api_key', ''));
        if ($apiKey === '' || (empty($selectedIds) && empty($unlinkIds))) {
            return;
        }

        $attrName  = trim((string) $this->params->get('first_name_attr', 'NOMBRE')) ?: 'NOMBRE';
        $firstName = trim((string) ($user['name'] ?? ''));

        $payload = [
            'email'         => trim((string) $user['email']),
            'attributes'    => [
                $attrName => $firstName,
            ],
            'updateEnabled' => true,
        ];

        if (!empty($selectedIds)) {
            $payload['listIds'] = array_values($selectedIds);
        }
        if (!empty($unlinkIds) && !$isNew) {
            $payload['unlinkListIds'] = array_values($unlinkIds);
        }

        try {
            $http = HttpFactory::getHttp();
            $response = $http->post(
                'https://api.brevo.com/v3/contacts',
                json_encode($payload, JSON_UNESCAPED_UNICODE),
                [
                    'accept'       => 'application/json',
                    'content-type' => 'application/json',
                    'api-key'      => $apiKey,
                ],
                10
            );

            if (!in_array((int) $response->code, [200, 201, 204], true) && (int) $this->params->get('debug_log', 0) === 1) {
                Log::addLogger(['text_file' => 'plg_user_pgbrevo.php'], Log::ALL, ['plg_user_pgbrevo']);
                Log::add('Brevo API HTTP ' . $response->code . ': ' . $response->body, Log::WARNING, 'plg_user_pgbrevo');
            }
        } catch (\Throwable $e) {
            if ((int) $this->params->get('debug_log', 0) === 1) {
                Log::addLogger(['text_file' => 'plg_user_pgbrevo.php'], Log::ALL, ['plg_user_pgbrevo']);
                Log::add('Brevo Exception: ' . $e->getMessage(), Log::ERROR, 'plg_user_pgbrevo');
            }
        }
    }

    private function saveUserListPrefs(int $userId, array $selectedIds): void
    {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $del = $db->getQuery(true)
                ->delete($db->quoteName('#__user_profiles'))
                ->where($db->quoteName('user_id') . ' = ' . $userId)
                ->where($db->quoteName('profile_key') . ' = ' . $db->quote('pgbrevo.lists'));
            $db->setQuery($del)->execute();

            $ins = (object) [
                'user_id'       => $userId,
                'profile_key'   => 'pgbrevo.lists',
                'profile_value' => json_encode(array_values($selectedIds)),
                'ordering'      => 1,
            ];
            $db->insertObject('#__user_profiles', $ins);
        } catch (\Throwable $e) {
            // Silencioso
        }
    }
}
