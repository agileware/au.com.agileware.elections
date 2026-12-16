<?php

require_once 'elections.civix.php';
use \Symfony\Component\DependencyInjection\ContainerBuilder;
use \Symfony\Component\Config\Resource\FileResource;
use CRM_Elections_ExtensionUtil as E;

/**
 * Implements hook_civicrm_container()
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_container/
 *
 * @return void
 */
function elections_civicrm_container(ContainerBuilder $container) {
	$container->addResource(new FileResource(E::path('CRM/Elections/Tokens.php')));
	$dispatcher = $container->findDefinition('dispatcher');
	$dispatcher->addMethodCall('addListener', ['civi.token.eval', ['CRM_Elections_Tokens', 'evaluate']]);
	$dispatcher->addMethodCall('addListener', ['civi.token.list', ['CRM_Elections_Tokens', 'register']]);
  $container->addCompilerPass(new Civi\Elections\CompilerPass());
}

/**
 * Implements hook_civicrm_config().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_config
 */
function elections_civicrm_config(&$config) {
  _elections_civix_civicrm_config($config);
  // After Afform has added its page routes (a late priority), give the extension's own list pages their real
  // permissions: see elections_afform_route_permissions().
  // (Added on each boot: the dispatcher can be rebuilt, for example between headless tests; the listener only sets
  // values, so running it twice does no harm.)
  Civi::dispatcher()->addListener('hook_civicrm_alterMenu', 'elections_afform_route_permissions', -1000);
}

/**
 * Give each of the extension's Afform list pages (ang/*.aff.php with a server_route) the permissions written in it,
 * checked by CiviCRM's usual route check.
 *
 * Without this the routes under civicrm/elections/ take the access callback of their parent route, civicrm/elections
 * (CRM_Elections_Permission::check: view Elections or a personal link), so anyone who may take part passed the route
 * check; and Afform's own "@afform:<name>" check is granted to anyone with access CiviCRM. The page then could not
 * load the form for a person without its permission and showed "Index 0 not found in api results" with an HTTP 500,
 * rather than refusing (no data was shown: the APIs check their own permissions). With the form's permissions on
 * the route, CiviCRM refuses such a person with its usual page.
 *
 * @param \Civi\Core\Event\GenericHookEvent $event
 */
function elections_afform_route_permissions($event) {
  $items = &$event->items;
  foreach (glob(E::path('ang') . '/*.aff.php') ?: [] as $file) {
    $meta = include $file;
    $route = $meta['server_route'] ?? NULL;
    if (!$route || empty($meta['permission']) || !isset($items[$route])) {
      continue;
    }
    $operator = strtolower($meta['permission_operator'] ?? 'AND') === 'or' ? 'or' : 'and';
    $items[$route]['access_callback'] = ['CRM_Core_Permission', 'checkMenu'];
    $items[$route]['access_arguments'] = [(array) $meta['permission'], $operator];
  }
}

/**
 * Implements hook_civicrm_install().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_install
 */
function elections_civicrm_install() {
  _elections_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_enable
 */
function elections_civicrm_enable() {
  _elections_civix_civicrm_enable();
}

// --- Functions below this ship commented out. Uncomment as required. ---

/**
 * Implements hook_civicrm_pre().
 *
 * Business rules that must hold however an election is changed - the forms, the
 * API, or an inline edit in a SearchKit list.
 */
function elections_civicrm_pre($op, $objectName, $id, &$params) {
  CRM_Elections_Helper_Guard::pre($op, $objectName, $id, $params);
  if ($objectName === 'ElectionPosition' && in_array($op, ['create', 'edit', 'delete'], TRUE)) {
    $changesThePosition = TRUE;
    if ($op === 'edit' && $id) {
      // Writing a result (the status of the count) is not a change to the position itself.
      $current = CRM_Core_DAO::executeQuery('SELECT ' . implode(', ', CRM_Elections_BAO_ElectionPosition::DEFINING_FIELDS) . ' FROM civicrm_election_position WHERE id = %1', [1 => [$id, 'Positive']]);
      $current->fetch();
      $changesThePosition = FALSE;
      foreach (CRM_Elections_BAO_ElectionPosition::DEFINING_FIELDS as $field) {
        if (array_key_exists($field, (array) $params) && CRM_Elections_BAO_ElectionPosition::normalise($field, $params[$field]) !== CRM_Elections_BAO_ElectionPosition::normalise($field, $current->$field)) {
          $changesThePosition = TRUE;
        }
      }
    }
    if ($changesThePosition) {
      $electionId = $params['election_id'] ?? ($id ? CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_ElectionPosition', $id, 'election_id') : NULL);
      if ($electionId) {
        CRM_Elections_BAO_ElectionPosition::assertCanChange($electionId);
      }
      // Moving a position (drag and drop sets its order to where it was dropped): make room by
      // shifting the others, so every position keeps its own place.
      if ($op === 'edit' && $id && isset($params['sortorder']) && $params['sortorder'] !== '') {
        $oldOrder = (int) $current->sortorder;
        $newOrder = (int) $params['sortorder'];
        // APIv4 (SortableEntity) has already made room by the time this runs; other routes have not,
        // and then another position of the election still holds the place being moved into.
        $placeTaken = (int) CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_election_position WHERE election_id = %1 AND sortorder = %2 AND id <> %3', [
          1 => [(int) $current->election_id, 'Integer'],
          2 => [$newOrder, 'Integer'],
          3 => [(int) $id, 'Integer'],
        ]);
        if ($oldOrder !== $newOrder && $placeTaken > 0) {
          CRM_Utils_Weight::updateOtherWeights('CRM_Elections_DAO_ElectionPosition', $oldOrder, $newOrder, ['election_id' => (int) $current->election_id], 'sortorder');
        }
      }
    }
  }
  if ($objectName === 'ElectionNomination' && $op === 'edit' && $id) {
    CRM_Elections_BAO_ElectionNomination::assertCanChange($id, (array) $params);
  }

  if ($objectName === 'Election' && $op === 'edit' && $id) {
    $isVisibleNow = CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $id, 'is_visible');
    $limit = isset($params['limit_one_position_per_person']) ? (bool) $params['limit_one_position_per_person'] : NULL;
    if (!$isVisibleNow && !empty($params['is_visible'])) {
      CRM_Elections_BAO_Election::assertCanActivate($id, $limit);
    }
    elseif ($isVisibleNow && $limit && !CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $id, 'limit_one_position_per_person')) {
      CRM_Elections_BAO_Election::assertDistinctPositionOrder($id);
    }
  }
  // A position added to an election that is already active is checked here, as activation has passed.
  if ($objectName === 'ElectionPosition' && $op === 'create' && !empty($params['election_id']) && isset($params['sortorder']) && $params['sortorder'] !== '') {
    $election = CRM_Core_DAO::executeQuery('SELECT is_visible, limit_one_position_per_person FROM civicrm_election WHERE id = %1', [1 => [(int) $params['election_id'], 'Integer']]);
    if ($election->fetch() && $election->is_visible && $election->limit_one_position_per_person) {
      CRM_Elections_BAO_Election::assertDistinctPositionOrder($params['election_id'], $params['sortorder']);
    }
  }
}

/**
 * Implements hook_civicrm_post(): the audit log.
 */
function elections_civicrm_post($op, $objectName, $objectId, &$objectRef) {
  CRM_Elections_Helper_Guard::post($op, $objectName, $objectId, $objectRef);
}

/**
 * Implements hook_civicrm_merge(): when two contacts are merged, move what they did in elections to the
 * contact that is kept, so deleting the other contact does not remove or change anything.
 */
function elections_civicrm_merge($type, &$data, $mainId = NULL, $otherId = NULL, $tables = NULL) {
  if ($type !== 'sqls' || !$mainId || !$otherId) {
    return;
  }
  $main = (int) $mainId;
  $other = (int) $otherId;
  $data[] = "UPDATE civicrm_election_nomination SET member_nominee = $main WHERE member_nominee = $other";
  $data[] = "UPDATE civicrm_election_nomination_seconder SET member_nominator = $main WHERE member_nominator = $other";
  // A ballot the kept contact also cast stays where it is: one ballot for each person.
  $data[] = "UPDATE IGNORE civicrm_election_vote SET member_id = $main WHERE member_id = $other";
  $data[] = "UPDATE IGNORE civicrm_election_option_vote SET member_id = $main WHERE member_id = $other";
}

/**
 * Election pages and forms can carry a personal link (the contact id and checksum are in the address).
 * Ask the browser not to pass that address on to any other site (through the Referer header, for
 * example when a candidate's statement link is followed). Requests inside this site still carry it,
 * which the nominee search relies on.
 */
function elections_send_referrer_policy() {
  CRM_Utils_System::setHttpHeader('Referrer-Policy', 'same-origin');
  // Some sites (Joomla's HTTP headers plugin, for one) send their own header after ours, so the policy is
  // also given in the page itself, which the browser applies whatever the headers say.
  Civi::resources()->addMarkup('<meta name="referrer" content="same-origin">', ['region' => 'html-header', 'weight' => -100]);
}

/**
 * Implements hook_civicrm_pageRun().
 */
function elections_civicrm_pageRun(&$page) {
  if ($page instanceof CRM_Elections_Page_Base) {
    elections_send_referrer_policy();
  }
  // The SearchKit screens are drawn by Afform: give them the breadcrumb of the election, not CiviCRM's menu trail.
  if (class_exists('CRM_Afform_Page_AfformBase') && $page instanceof CRM_Afform_Page_AfformBase) {
    CRM_Elections_Helper_Frame::applyToListPage();
  }
}

/**
 * Implements hook_civicrm_buildForm().
 */
function elections_civicrm_buildForm($formName, &$form) {
  if ($form instanceof CRM_Elections_Form_Base) {
    elections_send_referrer_policy();
  }
  CRM_Elections_Helper_SettingsFrame::buildForm($formName, $form);
}

/**
 * Implements hook_civicrm_preProcess().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_preProcess
 *
 */
function elections_civicrm_preProcess($formName, &$form) {
  if ($formName == 'CRM_Core_Form_ShortCode') {
    $form->components['elections'] = [
      'label'  => 'Elections',
      'select' => [],
    ];
    $form->components['electioninfo'] = [
      'label'  => 'Election Info',
      'select' => [
        'key' => 'id',
        'entity' => 'Election',
        'api' => [
          'params' => [
            'is_deleted' => 0,
          ],
        ],
      ],
    ];
    $form->options[] = [
      'key' => 'action',
      'components' => ['elections'],
      'options' => [
        'visible' => 'Display visible elections',
        'hidden'  => 'Display non visible elections',
      ],
    ];
  }
}

/**
 * Hide breadcrumb and Footer from the pages/forms.
 * @param $pageOrForm
 */
function hideNonRequiredItemsOnPage($pageOrForm) {
  $pageOrForm->assign('breadcrumb', FALSE);
  $pageOrForm->assign('urlIsPublic', TRUE);
}

if (CRM_Core_Config::singleton()->userFramework == 'WordPress') {
  /**
   * Add wordpress filters to expose Election pages as shortcode.
   */
  if (function_exists('add_filter')) {
    add_filter('shortcode_atts_civicrm', 'elections_amend_shortcode_attributes', 10, 4);
    add_filter('civicrm_shortcode_preprocess_atts', 'elections_civicrm_amend_args', 10, 2);
  }
  /**
   * Filter the CiviCRM shortcode arguments.
   *
   * Add our components and a CiviCRM path.
   *
   * @param array $args Existing shortcode arguments.
   * @param array $shortcode_atts Shortcode attributes.
   * @return array $args Modified shortcode arguments.
   */
  function elections_civicrm_amend_args($args, $shortcode_atts) {
    $args['fs'] = TRUE;

    if ($shortcode_atts['component'] == 'elections') {
      $args['q'] = 'civicrm/elections';
      $args['component'] = 'elections';
      if ($shortcode_atts['action'] != 'all') {
        $args['eaction'] = $shortcode_atts['action'];
        if ($shortcode_atts['viewpageid']) {
          $args['evaction'] = get_permalink($shortcode_atts['viewpageid']);
        }
      }
    }
    if ($shortcode_atts['component'] == 'electioninfo') {
      $args['q'] = 'civicrm/elections/view';
      $args['component'] = 'electioninfo';
      if (isset($shortcode_atts['id']) && !empty($shortcode_atts['id'])) {
        $args['eid'] = $shortcode_atts['id'];
        $args['sse'] = TRUE;
      }
    }

    return $args;
  }

  /**
   * Ammend custom shortcode attributes for this extension.
   *
   * @param $out
   * @param $pairs
   * @param $atts
   * @param $shortcodename
   * @return mixed
   */
  function elections_amend_shortcode_attributes($out, $pairs, $atts, $shortcodename) {
    if (isset($atts['viewpageid']) && !empty($atts['viewpageid'])) {
      $out['viewpageid'] = $atts['viewpageid'];
    }
    return $out;
  }
}

/**
 * Implements hook_civicrm_navigationMenu().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_navigationMenu
 *
 */
function elections_civicrm_navigationMenu(&$menu) {
  _elections_civix_insert_navigation_menu($menu, NULL, [
    'label' => E::ts('Elections'),
    'name' => 'Elections',
    'icon'     => 'crm-i fa-check-square-o',
    'url' => 'civicrm/elections/manage',
    'permission' => 'access CiviCRM,administer Elections',
    'operator' => 'AND',
    'weight' => 62,

  ]);

  // For people who manage candidates only: the page that lists the elections, each leading to its candidates.
  _elections_civix_insert_navigation_menu($menu, NULL, [
    'label' => E::ts('Election Candidates'),
    'name' => 'ElectionCandidates',
    'icon'     => 'crm-i fa-users',
    'url' => 'civicrm/elections/candidate-list',
    'permission' => 'access CiviCRM,manage Election candidates',
    'operator' => 'AND',
    'weight' => 63,
  ]);

  _elections_civix_insert_navigation_menu($menu, 'Administer/System Settings', [
    'label' => E::ts('Elections Settings'),
    'name' => 'configureElections',
    'url' => 'civicrm/admin/setting/elections',
    'permission' => 'administer CiviCRM',

  ]);
}

/**
 * Implements hook_civicrm_coreResourceList().
 *
 */
function elections_civicrm_coreResourceList(&$list, $region) {
  Civi::resources()->addStyleFile('au.com.agileware.elections', 'css/electionforms.css', 0, $region);
}

/**
 * Check if the logged in user may administer elections.
 *
 * @return bool
 * @throws CRM_Core_Exception
 */
function isElectionAdmin() {
  return CRM_Core_Permission::check('administer Elections');
}

/**
 * Check if the logged in user may add candidates and edit their statements: an administrator, or a person given
 * only "manage Election candidates" (for example a returning officer).
 *
 * @return bool
 */
function canManageElectionCandidates() {
  return CRM_Core_Permission::check([['administer Elections', 'manage Election candidates']]);
}

/**
 * Send the HTTP status of a refused or missing page (403 or 404) on WordPress, Drupal and Joomla.
 *
 * The page is still drawn as usual, so the person reads the reason. A popup is left alone: CiviCRM shows a failed
 * popup as a network error, not as the message. Nothing is sent once the page has started to be written.
 *
 * @param int $code
 */
function electionsSetHttpStatus($code) {
  $code = (int) $code;
  if (CRM_Utils_Request::retrieve('snippet', 'String')) {
    return;
  }
  try {
    $framework = CRM_Core_Config::singleton()->userFramework;
    if ($framework === 'WordPress') {
      if (!headers_sent() && function_exists('status_header')) {
        status_header($code);
      }
      return;
    }
    if ($framework === 'Joomla' && class_exists('\Joomla\CMS\Factory')) {
      \Joomla\CMS\Factory::getApplication()->setHeader('status', (string) $code, TRUE);
    }
    elseif (strpos((string) $framework, 'Drupal') === 0 && class_exists('\Drupal') && \Drupal::hasContainer()) {
      // Drupal answers with its own response object, so the status is set on it as it leaves.
      \Drupal::service('event_dispatcher')->addListener('kernel.response', function ($event) use ($code) {
        $event->getResponse()->setStatusCode($code);
      }, -1000);
    }
    if (!headers_sent()) {
      http_response_code($code);
    }
  }
  catch (\Throwable $e) {
    Civi::log()->debug('Elections: could not send the HTTP status {code}: {message}', ['code' => $code, 'message' => $e->getMessage()]);
  }
}

/**
 * What a person who may not see a page is told, and the one link that helps them.
 *
 * Someone with no login and no valid personal link is asked to log in. Anyone else is told they have no access
 * and who to ask. Nothing says whether the election exists.
 *
 * @return array
 *   The message, then the options for throwAccessDeniedException().
 */
function electionsNoAccess() {
  $loggedIn = CRM_Core_Session::singleton()->getLoggedInContactID();
  if (empty($loggedIn) && empty(CRM_Elections_Helper_Eligibility::getActingContactId())) {
    return [
      E::ts('You need to be logged in to see this election. Log in, or use your personal link.'),
      ['return_button_text' => E::ts('Log in'), 'return_button_action' => electionsLoginUrl()],
    ];
  }
  return [E::ts('You do not have access to this page. Ask the organisers if you think you should.'), []];
}

/**
 * The login page, coming back to the page the person asked for.
 *
 * @return string
 */
function electionsLoginUrl() {
  $query = [];
  foreach (['eid', 'enid'] as $key) {
    $value = CRM_Utils_Request::retrieve($key, 'Positive');
    if ($value) {
      $query[$key] = $value;
    }
  }
  return getLoginPageURL(CRM_Utils_System::url(CRM_Utils_System::currentPath(), $query, TRUE, NULL, FALSE, TRUE));
}

/**
 * The list of elections, keeping a personal link working for a person who has no login.
 *
 * @return string
 */
function electionsListUrl() {
  $url = Civi::url('current://civicrm/elections');
  $personal = ltrim(CRM_Elections_Page_Elections::personalLinkQuery(), '&');
  if ($personal !== '') {
    $url->addQuery($personal);
  }
  return (string) $url->setHtmlEscape(FALSE);
}

/**
 * Throw unauthorized message if logged in contact is not allowed to perform certain actions.
 *
 * @throws CRM_Extension_Exception
 * @throws CRM_Core_Exception
 */
function throwUnauthorizedMessageIfRequired($formOrPage) {
  if (!isElectionAdmin()) {
    [$message, $options] = electionsNoAccess();
    throwAccessDeniedException($formOrPage, $message, $options);
    return TRUE;
  }
  return FALSE;
}

/**
 * Throw access denied exception with custom message.
 *
 * Writes the page the person sees (CRM/Elections/Helper/Error.tpl): the message, and one link away from it.
 *
 * @param $exceptionMessage
 *   What the person cannot do and how to get access, already translated.
 * @param array $pageOptions
 *   - return_button_text, return_button_action: the link, both already translated and ready to print. Without
 *     them the link is "View Elections".
 *   - status: the HTTP status to send, 403 unless the page says otherwise.
 *   - kind: error (the default), or status for a page that tells the person where things stand and is not a
 *     refusal.
 *   - title: the page title.
 * @throws CRM_Extension_Exception
 */
function throwAccessDeniedException($formOrPage, $exceptionMessage, $pageOptions = []) {
  $formOrPage->throwError = TRUE;
  $formOrPage->assign('errormessage', $exceptionMessage);

  $text = $pageOptions['return_button_text'] ?? '';
  $action = $pageOptions['return_button_action'] ?? '';
  if ($text === '' || $action === '') {
    $text = E::ts('View Elections');
    $action = electionsListUrl();
  }
  $formOrPage->assign('return_button_text', $text);
  $formOrPage->assign('return_button_action', (string) $action);
  $formOrPage->assign('errorKind', ($pageOptions['kind'] ?? 'error') === 'status' ? 'status' : 'error');

  if (!empty($pageOptions['title'])) {
    CRM_Utils_System::setTitle($pageOptions['title']);
  }
  electionsSetHttpStatus($pageOptions['status'] ?? 403);
}

/**
 * Throw access denied exception if someone who cannot take part in the election tries to open one of its pages.
 *
 * @param $exceptionMessage
 * @throws CRM_Extension_Exception
 */
function throwNonMemberAccessDenied($formOrPage) {
  $formOrPage->assign('nonmember', TRUE);
  throwAccessDeniedException($formOrPage, E::ts('You are not in a group that can take part in this election. Ask the organisers if you think you should be.'), ['title' => E::ts('Access Denied')]);
}

/**
 * Throw access denied exception for a page.
 *
 * @throws CRM_Extension_Exception
 */
function throwAccessDeniedPage($formOrPage) {
  [$message, $options] = electionsNoAccess();
  throwAccessDeniedException($formOrPage, $message, $options + ['title' => E::ts('Access Denied')]);
}

/**
 * Show the page that says an election, or a person's nomination in it, could not be found (HTTP 404).
 *
 * @param string $message
 *   Already translated. The election is the default.
 */
function throwNotFoundPage($formOrPage, $message = '') {
  throwAccessDeniedException($formOrPage, $message !== '' ? $message : E::ts('This election could not be found.'), [
    'status' => 404,
    'title' => E::ts('Not Found'),
  ]);
}

/**
 * Find the election for a page or form. When there is none, the page becomes the "not found" page.
 *
 * @param int $electionId
 *
 * @return CRM_Elections_BAO_Election|null
 *   NULL once the page has been turned into the "not found" page: the caller shows it and stops.
 */
function findElectionForPage($formOrPage, $electionId) {
  if ($electionId && CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_election WHERE id = %1', [1 => [(int) $electionId, 'Integer']])) {
    return findElectionById($electionId);
  }
  throwNotFoundPage($formOrPage);
  return NULL;
}

/**
 * Get election id from URL.
 *
 * @return mixed
 * @throws CRM_Core_Exception
 * @throws CRM_Extension_Exception
 */
function retrieveElectionIdFromUrl($form)
{
    $eId = CRM_Utils_Request::retrieve('eid', 'Positive', $form, FALSE, 0);
    if (!$eId) {
        throwNotFoundPage($form, E::ts('This page needs an election. Go to the list of elections and choose one.'));
        return -1;
    }
    return $eId;
}

/**
 * Get cs and cid from URL.
 *
 * @return mixed
 * @throws CRM_Core_Exception
 * @throws CRM_Extension_Exception
 */
function retrieveContactChecksumFromUrl( $form )
{
  $cid = CRM_Utils_Request::retrieve('cid', 'Positive');
  $cs = CRM_Utils_Request::retrieve('cs', 'String');

  // Only validate cs and cid if the user is not logged in
  if ( empty( \CRM_Core_Session::getLoggedInContactID() ) && $cid && $cs ) {
    $results = \Civi\Api4\Contact::validateChecksum(FALSE)
                                  ->setContactId($cid)
                                  ->setChecksum($cs)
                                  ->execute()
                                  ->first();

    if ( !$results['valid'] ) {
      // Invalid checksum
      throwAccessDeniedException($form, E::ts('This personal link does not work. Log in, or ask the organisers for a new link.'), [
        'return_button_text' => E::ts('Log in'),
        'return_button_action' => electionsLoginUrl(),
        'title' => E::ts('Access Denied'),
      ]);
      return false;
    }

    return [ 'cid' => $cid, 'cs' => $cs ];
  }

  // Otherwise, something is missing
  throwAccessDeniedPage($form);
  return false;
}

/**
 * Check if page/form request is by wordpress shortcode.
 *
 * @return bool
 * @throws CRM_Core_Exception
 */
function isRequestUsingShortCode() {
  $form = NULL;
  $fs = CRM_Utils_Request::retrieve('fs', 'Boolean', $form, FALSE, FALSE);
  return ($fs) ? TRUE : FALSE;
}

/**
 * Find an election by given id.
 *
 * @param $electionId
 * @param $throwErrorIfNotFound
 * @return CRM_Elections_BAO_Election
 * @throws CRM_Extension_Exception
 */
function findElectionById($electionId, $throwErrorIfNotFound = TRUE) {
  if (!$electionId) {
    throw new CRM_Extension_Exception(E::ts('You are not authorised to access this page.'));
  }

  $election = new CRM_Elections_BAO_Election();
  $election->id = $electionId;

  if (!$election->find(TRUE) && $throwErrorIfNotFound) {
    throw new CRM_Extension_Exception(E::ts('You are not authorised to access this page.'));
  }

  $election->assignStatues();

  return $election;
}

/**
 * Declare a activity type which records nomination activity.
 *
 * Implements hook_civicrm_managed().
 */
function elections_civicrm_managed(&$entities) {
  $entities[] = [
    'module' => 'au.com.agileware.elections',
    'name' => 'nomination_option_value',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 3,
      'option_group_id' => 'activity_type',
      'label' => 'Nomination',
      'name' => 'Nomination',
      'description' => 'Nominated a person',
      'is_reserved' => 1,
      'weight' => 1,
      'is_active' => 1,
    ],
  ];
  $entities[] = [
    'module' => 'au.com.agileware.elections',
    'name' => 'vote_option_value',
    'entity' => 'OptionValue',
    'cleanup' => 'never',
    'params' => [
      'version' => 3,
      'option_group_id' => 'activity_type',
      'label' => 'Vote',
      'name' => 'Vote',
      'description' => 'Voted in an election',
      'is_reserved' => 1,
      'weight' => 1,
      'is_active' => 1,
    ],
  ];
}

/**
 * Check if the logged in person is allowed to vote and nominate in the election.
 *
 * @return bool
 * @throws CRM_Core_Exception
 */
function isLoggedInMemberAllowedToVote($electionId, $contactId = NULL) {
  return CRM_Elections_Helper_Eligibility::canVote($electionId, $contactId);
}

/**
 * Check if people are allowed to re-vote.
 *
 * @param $electionId
 *
 * @return bool
 */
function isMemberAllowedToReVote($electionId) {
  $election = findElectionById($electionId);
  return ($election->allow_revote != 0);
}

/**
 * Check if logged in user has already voted or not.
 *
 * @param $electionId
 * @return bool
 * @throws CRM_Core_Exception
 */
function hasLoggedInUserAlreadyVoted($electionId, $memberId = NULL) {
  return CRM_Elections_Helper_Eligibility::hasVoted($electionId, $memberId);
}

/**
 * Check if logged in user has already voted or not.
 *
 * @param $electionId
 * @return bool
 * @throws CRM_Core_Exception
 */
function getLoggedInUserVoteDate($electionId) {
  return CRM_Elections_Helper_Eligibility::getVoteDate($electionId);
}

/**
 * Implements hook_civicrm_permission().
 *
 */
function elections_civicrm_permission(&$permissions) {
  $permissions['administer Elections'] = [
    'label' => E::ts('CiviCRM: administer elections'),
    'description' => E::ts('Grants the necessary permissions for administrating elections in CiviCRM.'),
  ];
  $permissions['manage Election candidates'] = [
    'label' => E::ts('CiviCRM: manage Election candidates'),
    'description' => E::ts('Add candidates to elections and edit their statements, without setting up or changing elections. Give it with access CiviCRM.'),
  ];
  $permissions['view Elections'] = [
    'label' => E::ts('CiviCRM: view Elections'),
    'description' => E::ts('Grants the necessary permissions for participating in elections.'),
  ];
}

/**
 * Shuffle the array keeping the keys.
 *
 * @param $list
 * @return array
 */
function elections_shuffle_assoc($list) {
  if (!is_array($list)) {
    return $list;
  }

  $keys = array_keys($list);
  shuffle($keys);
  $random = [];
  foreach ($keys as $key) {
    $random[$key] = $list[$key];
  }
  return $random;
}

/**
 * @param $entity
 * @param $action
 * @param $params
 * @param $permissions
 * Implements hook_civicrm_alterAPIPermissions().
 */
function elections_civicrm_alterAPIPermissions($entity, $action, &$params, &$permissions) {
  // Logged in users need 'view Elections'. People using a personal checksum link are granted
  // it for the nominee search only, see elections_civicrm_permission_check().
  $permissions['election_nominee']['getlist'] = ['view Elections'];
}

/**
 * Implements hook_civicrm_permission_check().
 *
 * Someone using a personal link (checksum) is not logged in, so the nominee search on the
 * nomination form would be refused. The search page carries the link's `cid` and `cs` in its
 * address, repeated in the Referer of the search request. With a valid checksum the person is
 * granted just the permissions that one search needs, for that request only, rather than
 * granting them to everybody who is not logged in.
 */
function elections_civicrm_permission_check($permission, &$granted, $contactId) {
  static $checking = FALSE;
  if ($granted || $checking || !in_array($permission, ['access AJAX API', 'view Elections'], TRUE)) {
    return;
  }
  if (!empty(CRM_Core_Session::getLoggedInContactID())) {
    return;
  }
  if (strtolower($_REQUEST['entity'] ?? '') !== 'electionnominee' || strtolower($_REQUEST['action'] ?? '') !== 'getlist') {
    return;
  }
  $checking = TRUE;
  try {
    if (CRM_Elections_Helper_Eligibility::getActingContactId(TRUE)) {
      $granted = TRUE;
    }
  }
  finally {
    $checking = FALSE;
  }
}

/**
 * Helper function to get the login URL for the site.
 */
function getLoginPageURL( $redirect = '' ) {
  $config = CRM_Core_Config::singleton();
  $login_url = $config->userSystem->getLoginURL($redirect);

  switch (CIVICRM_UF) {
    case 'Drupal8':
      break;

    case 'Drupal':
    case 'Backdrop':
      // TODO
      break;

    case 'Joomla':
      // TODO
      break;

    case 'WordPress':
      $login_url = apply_filters( 'elections_get_login_page_url', $login_url, $redirect );
      break;
  }

  return $login_url;
}
