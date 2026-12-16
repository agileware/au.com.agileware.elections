<?php

/**
 * Rules for administering elections that must hold however a change is made - forms, API,
 * SearchKit inline edits and drag and drop.
 *
 * @group headless
 */
class CRM_Elections_AdminRulesTest extends api_v3_ElectionBaseTestCase {

  private function positionsInOrder($electionId) {
    return array_column(civicrm_api3('ElectionPosition', 'get', [
      'election_id' => $electionId,
      'options' => ['limit' => 0, 'sort' => 'sortorder ASC'],
      'sequential' => 1,
    ])['values'], 'name');
  }

  private function inactiveElection() {
    return $this->createElection(['is_visible' => 0, 'is_deleted' => 0]);
  }

  // ------------------------------------------------------------- activation

  public function testAnElectionWithoutPositionsCannotBeActivated() {
    $election = $this->inactiveElection();
    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage('Add at least one position');
    \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('is_visible', TRUE)->execute();
  }

  public function testAnElectionWithAPositionCanBeActivatedAndDeactivated() {
    $election = $this->inactiveElection();
    $this->createElectionPosition($election);
    \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('is_visible', TRUE)->execute();
    $this->assertEquals(1, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'is_visible'));
    \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('is_visible', FALSE)->execute();
    $this->assertEquals(0, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'is_visible'));
  }

  public function testEditingAnActiveElectionKeepsItActiveAndKeepsItsCreator() {
    $election = $this->inactiveElection();
    $this->createElectionPosition($election);
    \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('is_visible', TRUE)->execute();
    $creator = $this->individualCreate();
    CRM_Core_DAO::executeQuery('UPDATE civicrm_election SET created_by = %1 WHERE id = %2', [1 => [$creator, 'Integer'], 2 => [$election['id'], 'Integer']]);

    // What the Edit Election form adds to a save: nothing for an election that exists, so it is not switched off.
    $this->assertSame([], CRM_Elections_Form_CreateElection::valuesForNewElection($election['id']));
    $new = CRM_Elections_Form_CreateElection::valuesForNewElection(0);
    $this->assertSame(0, $new['is_visible']);
    $this->assertArrayHasKey('created_by', $new);

    $params = ['id' => $election['id'], 'name' => 'Renamed ' . uniqid()];
    foreach (['visibility_start_date', 'visibility_end_date', 'nomination_start_date', 'nomination_end_date', 'advertise_candidates_date', 'voting_start_date', 'voting_end_date', 'result_date'] as $field) {
      $params[$field] = CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], $field);
    }
    // Someone else edits it.
    $editor = $this->individualCreate();
    CRM_Core_Session::singleton()->set('userID', $editor);
    try {
      $this->callAPISuccess('Election', 'create', $params);
    }
    finally {
      CRM_Core_Session::singleton()->set('userID', NULL);
    }

    $this->assertEquals(1, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'is_visible'));
    $this->assertEquals($creator, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'created_by'));
    $this->assertEquals($params['name'], CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'name'));
  }

  // ------------------------------------------------- active (locked) and stage

  public function testStageAndLockedFollowTheElectionsState() {
    $cases = [
      [api_v3_ElectionBaseTestCase::$ELECTION_NOT_STARTED, 1, 'upcoming', FALSE],
      [api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, 1, 'nominations', TRUE],
      [api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, 0, 'inactive', FALSE],
      [api_v3_ElectionBaseTestCase::$ELECTION_ADVERTISE_CANDIDATES_STARTED, 1, 'candidates', TRUE],
      [api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, 1, 'voting', TRUE],
    ];
    foreach ($cases as [$state, $visible, $stage, $locked]) {
      $election = $this->editElectionByState($state, $this->inactiveElection());
      CRM_Core_DAO::executeQuery('UPDATE civicrm_election SET is_visible = %2 WHERE id = %1', [1 => [$election['id'], 'Integer'], 2 => [$visible, 'Integer']]);
      $row = \Civi\Api4\Election::get(FALSE)->addSelect('is_locked', 'stage')->addWhere('id', '=', $election['id'])->execute()->single();
      $this->assertSame($stage, $row['stage'], "$state, visible $visible");
      $this->assertSame($locked, (bool) $row['is_locked'], "$state, visible $visible");
    }
  }

  /**
   * The stage of an election is worked out in three places: the Stage column of Manage Elections (SQL, in
   * ElectionSpecProvider), Election::getStage() for the overview and the stepper, and the card on the front end
   * list of elections. Their keys differ; the stage and the words a person reads must be the same in all three.
   */
  public function testTheThreeWaysOfWorkingOutTheStageAgree() {
    $at = fn($days) => date('Y-m-d H:i:s', strtotime("$days days"));
    // For each state: the days from now of nominations open, nominations close, candidates advertised, voting
    // opens, voting closes and results; whether results are generated; whether the election is active; then the
    // key each of the three gives, and the words.
    $cases = [
      'not started' => [[2, 4, 6, 8, 10, 12], 0, 1, 'upcoming', 'upcoming', 'upcoming', 'Not started'],
      'nominations open' => [[-2, 4, 6, 8, 10, 12], 0, 1, 'nominations', 'nominations', 'nominations', 'Nominations open'],
      'nominations closed, candidates not yet advertised' => [[-4, -2, 6, 8, 10, 12], 0, 1, 'nominations_closed', 'advertise', 'advertise', 'Nominations closed'],
      'candidates advertised' => [[-6, -4, -2, 8, 10, 12], 0, 1, 'candidates', 'advertise', 'advertise', 'Candidates advertised'],
      'voting open' => [[-8, -6, -4, -2, 10, 12], 0, 1, 'voting', 'voting', 'voting', 'Voting open'],
      'voting closed, results not yet due' => [[-10, -8, -6, -4, -2, 12], 0, 1, 'voting_closed', 'closed', 'closed', 'Voting closed'],
      'results due but not generated' => [[-12, -10, -8, -6, -4, -2], 0, 1, 'voting_closed', 'closed', 'closed', 'Voting closed'],
      'results generated but not yet due' => [[-10, -8, -6, -4, -2, 12], 1, 1, 'voting_closed', 'closed', 'closed', 'Voting closed'],
      'results published' => [[-12, -10, -8, -6, -4, -2], 1, 1, 'results', 'results', 'results', 'Results published'],
      'inactive, whatever the dates say' => [[-8, -6, -4, -2, 10, 12], 0, 0, 'inactive', 'inactive', 'inactive', 'Inactive'],
    ];
    $election = $this->inactiveElection();
    $columns = ['nomination_start_date', 'nomination_end_date', 'advertise_candidates_date', 'voting_start_date', 'voting_end_date', 'result_date'];
    foreach ($cases as $state => [$days, $generated, $active, $listKey, $pageKey, $cardKey, $words]) {
      $dates = array_combine($columns, array_map($at, $days));
      $sets = [];
      $params = [1 => [$election['id'], 'Integer'], 2 => [$generated, 'Integer'], 3 => [$active, 'Integer']];
      foreach (array_values($dates) as $i => $value) {
        $sets[] = $columns[$i] . ' = %' . ($i + 4);
        $params[$i + 4] = [$value, 'String'];
      }
      CRM_Core_DAO::executeQuery('UPDATE civicrm_election SET has_results_generated = %2, is_visible = %3, ' . implode(', ', $sets) . ' WHERE id = %1', $params);

      // 1. The Stage column of Manage Elections.
      $list = \Civi\Api4\Election::get(FALSE)->addSelect('stage')->addWhere('id', '=', $election['id'])->execute()->single()['stage'];
      $this->assertSame($listKey, $list, "Manage Elections: $state");
      $this->assertSame($words, \Civi\Api4\Service\Spec\Provider\ElectionSpecProvider::getStages()[$list], "Manage Elections words: $state");

      // 2. The overview and the stepper.
      $page = findElectionById($election['id'])->getStage();
      $this->assertSame($pageKey, $page['key'], "getStage: $state");
      $this->assertSame($words, $page['label'], "getStage words: $state");

      // 3. The card on the list of elections, given what CRM_Elections_Page_Elections::modifyElectionValues() gives it.
      $between = fn($from, $to = NULL) => CRM_Elections_BAO_Election::isTodayBetweenDates($from, $to);
      $card = CRM_Elections_Helper_ElectionStatus::card($dates + [
        'is_visible' => $active,
        'hasNominationsStarted' => $between($dates['nomination_start_date']),
        'isNominationsInProgress' => $between($dates['nomination_start_date'], $dates['nomination_end_date']),
        'advertiseCandidatesStarted' => $between($dates['advertise_candidates_date']),
        'isVotingStarted' => $between($dates['voting_start_date']),
        'isVotingEnded' => $between($dates['voting_end_date']),
        'isResultsOut' => $between($dates['result_date']) && $generated,
      ]);
      $this->assertSame($cardKey, $card['stage'], "card: $state");
      $this->assertSame($words, $card['stageLabel'], "card words: $state");
    }
  }

  /**
   * CiviCRM 6.19 and later hide an exception's message from an AJAX caller (SearchKit drag and drop, editing
   * in place) behind "Sorry an error occurred ... (Error ID ...)" unless the exception says it is safe to show.
   */
  public function testRefusalsCarryTheirReasonToAjaxCallers() {
    $election = $this->inactiveElection();
    $position = $this->createElectionPosition($election);
    $election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $election);
    $this->callAPISuccess('Election', 'create', ['id' => $election['id'], 'is_visible' => 1] + $election);
    try {
      \Civi\Api4\ElectionPosition::update(FALSE)->addWhere('id', '=', $position['id'])->addValue('sortorder', 7)->execute();
      $this->fail('A move must be refused.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertTrue($e->getErrorData()['show_detailed_error'] ?? FALSE);
      $this->assertStringContainsString('This election is active, so its positions cannot be changed', $e->getMessage());
    }
  }

  public function testAStartedElectionCannotBeSwitchedOffExceptByWithdrawing() {
    $election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->inactiveElection());
    CRM_Core_DAO::executeQuery('UPDATE civicrm_election SET is_visible = 1 WHERE id = %1', [1 => [$election['id'], 'Integer']]);
    try {
      \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('is_visible', FALSE)->execute();
      $this->fail('Switching off an active election must be refused.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('Use Deactivate', $e->getMessage());
    }
    $this->assertEquals(1, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'is_visible'));

    CRM_Elections_Helper_Guard::$withdrawing = TRUE;
    try {
      \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('is_visible', FALSE)->execute();
    }
    finally {
      CRM_Elections_Helper_Guard::$withdrawing = FALSE;
    }
    $this->assertEquals(0, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $election['id'], 'is_visible'));
  }

  public function testTheReasonAnElectionCannotBeEditedOrDeletedIsASentenceThatSaysWhatToDo() {
    $election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->inactiveElection());
    CRM_Core_DAO::executeQuery('UPDATE civicrm_election SET is_visible = 1 WHERE id = %1', [1 => [$election['id'], 'Integer']]);
    $loaded = findElectionById($election['id']);
    foreach ([$loaded->canEdit(), $loaded->canDelete()] as $reason) {
      $this->assertIsString($reason);
      $this->assertStringContainsString('Deactivate the election', $reason);
      $this->assertStringEndsWith('.', $reason);
    }
  }

  // -------------------------------------------------------------- positions

  public function testPositionsAreLockedOnceTheElectionHasStarted() {
    $election = $this->inactiveElection();
    $position = $this->createElectionPosition($election);
    $election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $election);
    $this->callAPISuccess('Election', 'create', ['id' => $election['id'], 'is_visible' => 1] + $election);

    foreach ([['name' => 'Changed'], ['sortorder' => 9], ['quantity' => 4]] as $change) {
      try {
        \Civi\Api4\ElectionPosition::update(FALSE)->addWhere('id', '=', $position['id'])->setValues($change)->execute();
        $this->fail('Changing ' . key($change) . ' of a started election must be refused.');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('This election is active', $e->getMessage());
      }
    }
    try {
      \Civi\Api4\ElectionPosition::delete(FALSE)->addWhere('id', '=', $position['id'])->execute();
      $this->fail('Deleting a position of a started election must be refused.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('This election is active', $e->getMessage());
    }
    try {
      \Civi\Api4\ElectionPosition::create(FALSE)->setValues(['election_id' => $election['id'], 'name' => 'Late', 'quantity' => 1, 'sortorder' => 2])->execute();
      $this->fail('Adding a position to a started election must be refused.');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('This election is active', $e->getMessage());
    }
    $this->assertSame([$position['name']], $this->positionsInOrder($election['id']));
  }

  public function testMovingAPositionShiftsTheOthers() {
    $election = $this->inactiveElection();
    foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $i => $name) {
      $this->createElectionPosition($election, ['name' => $name, 'sortorder' => $i + 1]);
    }
    $gamma = civicrm_api3('ElectionPosition', 'getvalue', ['election_id' => $election['id'], 'name' => 'Gamma', 'return' => 'id']);
    // Drag and drop sets the moved position's order to where it was dropped.
    \Civi\Api4\ElectionPosition::update(FALSE)->addWhere('id', '=', $gamma)->addValue('sortorder', 1)->execute();
    $this->assertSame(['Gamma', 'Alpha', 'Beta', 'Delta'], $this->positionsInOrder($election['id']));

    $alpha = civicrm_api3('ElectionPosition', 'getvalue', ['election_id' => $election['id'], 'name' => 'Alpha', 'return' => 'id']);
    \Civi\Api4\ElectionPosition::update(FALSE)->addWhere('id', '=', $alpha)->addValue('sortorder', 4)->execute();
    $this->assertSame(['Gamma', 'Beta', 'Delta', 'Alpha'], $this->positionsInOrder($election['id']));
  }

  public function testResultsCanStillBeWrittenToAStartedElection() {
    $election = $this->inactiveElection();
    $position = $this->createElectionPosition($election);
    $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $election);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_election SET is_visible = 1 WHERE id = %1', [1 => [$election['id'], 'Integer']]);
    $this->callAPISuccess('ElectionPosition', 'create', [
      'id' => $position['id'],
      'election_id' => $election['id'],
      'result_status' => CRM_Elections_BAO_Election::$RESULTS_MAJORITY,
    ]);
    $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_MAJORITY, civicrm_api3('ElectionPosition', 'getvalue', ['id' => $position['id'], 'return' => 'result_status']));
  }

  public function testDuplicatingAPositionAppendsACopy() {
    $election = $this->inactiveElection();
    $position = $this->createElectionPosition($election, ['name' => 'Chair', 'quantity' => 2, 'sortorder' => 1]);
    $this->createElectionPosition($election, ['name' => 'Deputy', 'sortorder' => 2]);
    $copy = CRM_Elections_BAO_ElectionPosition::duplicate($position['id']);
    $this->assertSame('Copy of Chair', $copy['name']);
    $this->assertEquals(2, $copy['quantity']);
    $this->assertSame(['Chair', 'Deputy', 'Copy of Chair'], $this->positionsInOrder($election['id']));
  }

  // -------------------------------------------------------------- duplicate

  public function testDuplicatingAnElectionCopiesSettingsAndPositionsAsInactive() {
    $election = $this->createElection([
      'is_visible' => 0,
      'is_deleted' => 0,
      'required_nominations' => 3,
      'allow_revote' => 1,
      'show_statements' => 'inline',
      'show_photos' => 0,
      'name_format' => CRM_Elections_Helper_Candidate::NAME_NICK_LAST,
    ]);
    $this->createElectionPosition($election, ['name' => 'Chair', 'sortorder' => 1]);
    $this->createElectionPosition($election, ['name' => 'Treasurer', 'quantity' => 2, 'sortorder' => 2]);

    $copy = \Civi\Api4\Election::duplicate(FALSE)->setId($election['id'])->setName('Next year')->setShiftDays(365)->execute()->first();

    $this->assertSame('Next year', $copy['name']);
    $this->assertEmpty($copy['is_visible']);
    $this->assertEquals(3, $copy['required_nominations']);
    $this->assertEquals(1, $copy['allow_revote']);
    $this->assertSame('inline', $copy['show_statements']);
    $this->assertEquals(0, $copy['show_photos']);
    $this->assertSame(CRM_Elections_Helper_Candidate::NAME_NICK_LAST, $copy['name_format']);
    $this->assertSame($election['allowed_groups'], $copy['allowed_groups']);
    $this->assertSame(['Chair', 'Treasurer'], $this->positionsInOrder($copy['id']));

    $shift = strtotime($copy['voting_start_date']) - strtotime($election['voting_start_date']);
    $this->assertEqualsWithDelta(365 * 86400, $shift, 3700, 'Dates move by the same amount');
    // The original is untouched.
    $this->assertSame(['Chair', 'Treasurer'], $this->positionsInOrder($election['id']));
  }

  public function testDuplicateDoesNotCopyNominationsOrVotes() {
    $nomination = $this->createNomination();
    $copy = CRM_Elections_BAO_Election::duplicate($nomination['election']['id']);
    $positions = civicrm_api3('ElectionPosition', 'get', ['election_id' => $copy['id']])['values'];
    $this->assertCount(1, $positions);
    $this->assertSame(0, civicrm_api3('ElectionNomination', 'getcount', ['election_position_id' => ['IN' => array_keys($positions)]]));
  }

  public function testDuplicateKeepsTheOnePositionLimit() {
    $election = $this->inactiveElection();
    \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->addValue('limit_one_position_per_person', TRUE)->execute();
    $copy = CRM_Elections_BAO_Election::duplicate($election['id']);
    $this->assertEquals(1, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $copy['id'], 'limit_one_position_per_person'));
  }

  public function testTheOnePositionLimitIsLockedOnceVotedAndAudited() {
    $update = fn($electionId, $value) => \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $electionId)->addValue('limit_one_position_per_person', $value)->execute();
    $election = $this->inactiveElection();
    $update($election['id'], TRUE);
    $this->assertStringContainsString('limit_one_position_per_person', (string) CRM_Core_DAO::singleValueQuery('SELECT details FROM civicrm_election_audit WHERE election_id = %1 ORDER BY id DESC LIMIT 1', [1 => [$election['id'], 'Integer']]));

    $fixture = CRM_Elections_Test_CouncilFixture::create()->playUntil(CRM_Elections_Test_CouncilFixture::STAGE_VOTING);
    try {
      $update($fixture->electionId, TRUE);
      $this->fail('Changing the limit once people have voted must be refused');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('cannot be changed once people have voted', $e->getMessage());
    }
    $this->assertEquals(0, CRM_Core_DAO::getFieldValue('CRM_Elections_DAO_Election', $fixture->electionId, 'limit_one_position_per_person'));
  }

  public function testPositionsSharingAnOrderStopActivationWhenPeopleAreLimitedToOne() {
    $election = $this->inactiveElection();
    foreach (['Chair', 'Secretary'] as $name) {
      civicrm_api3('ElectionPosition', 'create', ['election_id' => $election['id'], 'name' => $name, 'quantity' => 1, 'sortorder' => 1]);
    }
    $set = fn(array $values) => \Civi\Api4\Election::update(FALSE)->addWhere('id', '=', $election['id'])->setValues($values)->execute();
    $refused = function (callable $change) {
      try {
        $change();
        $this->fail('Two positions with the same order must be refused');
      }
      catch (CRM_Core_Exception $e) {
        $this->assertStringContainsString('give every position its own order', $e->getMessage());
      }
    };

    // Without the limit the order only decides how they are listed.
    $set(['is_visible' => TRUE]);
    // It cannot then be turned on.
    $refused(fn() => $set(['limit_one_position_per_person' => TRUE]));

    $set(['is_visible' => FALSE]);
    $set(['limit_one_position_per_person' => TRUE]);
    $refused(fn() => $set(['is_visible' => TRUE]));

    $secretary = civicrm_api3('ElectionPosition', 'getsingle', ['election_id' => $election['id'], 'name' => 'Secretary']);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_election_position SET sortorder = 2 WHERE id = %1', [1 => [$secretary['id'], 'Integer']]);
    $set(['is_visible' => TRUE]);
    $refused(fn() => civicrm_api3('ElectionPosition', 'create', ['election_id' => $election['id'], 'name' => 'Treasurer', 'quantity' => 1, 'sortorder' => 2]));
    civicrm_api3('ElectionPosition', 'create', ['election_id' => $election['id'], 'name' => 'Treasurer', 'quantity' => 1, 'sortorder' => 3]);
  }

  // ---------------------------------------------------------------- overview

  public function testTheStageFollowsTheElectionThroughItsDates() {
    $fixture = CRM_Elections_Test_CouncilFixture::create();
    $expected = [
      CRM_Elections_Test_CouncilFixture::STAGE_NOMINATIONS => 'nominations',
      CRM_Elections_Test_CouncilFixture::STAGE_ADVERTISE => 'advertise',
      CRM_Elections_Test_CouncilFixture::STAGE_VOTING => 'voting',
      CRM_Elections_Test_CouncilFixture::STAGE_RESULTS => 'closed',
    ];
    foreach ($expected as $stage => $key) {
      $fixture->moveToStage($stage);
      $this->assertSame($key, findElectionById($fixture->electionId)->getStage()['key'], $stage);
    }
    // Results show once they have been generated after the result date.
    $fixture->generateResults();
    $this->assertSame('results', findElectionById($fixture->electionId)->getStage()['key']);
  }

  public function testAnInactiveElectionIsReportedAsInactive() {
    $election = $this->inactiveElection();
    $stage = findElectionById($election['id'])->getStage();
    $this->assertSame('inactive', $stage['key']);
    $counts = CRM_Elections_BAO_Election::getCounts($election['id']);
    $this->assertSame(0, $counts['positions']);
    $this->assertStringContainsString('Add at least one position', CRM_Elections_BAO_Election::getNextStep($stage, $counts));
  }

  public function testCountsFollowThePersonasThroughTheCouncilElection() {
    $fixture = CRM_Elections_Test_CouncilFixture::create()->playUntil(CRM_Elections_Test_CouncilFixture::STAGE_VOTING);
    $counts = CRM_Elections_BAO_Election::getCounts($fixture->electionId);
    $this->assertSame(6, $counts['positions']);
    $this->assertSame(17, $counts['nominations']);
    $this->assertSame(16, $counts['eligible'], 'Only the unseconded nomination is not eligible');
    $this->assertSame(11, $counts['candidates'], 'Eleven nominations were accepted and not withdrawn');
    $this->assertSame(38, $counts['ballots']);
  }

  public function testTurnoutPerPositionShowsCountsOnly() {
    $fixture = CRM_Elections_Test_CouncilFixture::create()->playUntil(CRM_Elections_Test_CouncilFixture::STAGE_VOTING);
    $turnout = CRM_Elections_BAO_Election::getTurnout($fixture->electionId);
    $this->assertSame(['President', 'Secretary', 'Treasurer', 'Council Member 1', 'Council Member 2', 'Council Member 3'], array_column($turnout, 'name'));
    foreach ($turnout as $row) {
      $this->assertSame(['name', 'isQuestion', 'candidates', 'ballots'], array_keys($row), 'No voter or candidate choice appears in the turnout');
      $this->assertGreaterThan(0, $row['ballots'], $row['name']);
      $this->assertLessThanOrEqual(38, $row['ballots'], $row['name']);
    }
    $this->assertSame(11, array_sum(array_column($turnout, 'candidates')));
  }

  public function testBallotsAreStillCountedAfterTheVotesAreAnonymised() {
    $fixture = CRM_Elections_Test_CouncilFixture::create()->playUntil(CRM_Elections_Test_CouncilFixture::STAGE_VOTING);
    foreach (range(1, 5) as $i) {
      $contactId = civicrm_api3('Contact', 'create', ['contact_type' => 'Individual', 'first_name' => 'Voter', 'last_name' => 'Activity' . $i])['id'];
      civicrm_api3('Activity', 'create', [
        'source_contact_id' => $contactId,
        'activity_type_id' => 'Vote',
        'status_id' => 'Completed',
        'source_record_id' => $fixture->electionId,
        'subject' => 'Voted in an election',
      ]);
    }
    $this->assertSame(5, CRM_Elections_BAO_Election::countVoters($fixture->electionId));

    (new CRM_Elections_Helper_Results())->removeVotes($fixture->electionId);

    $this->assertSame(5, CRM_Elections_BAO_Election::getCounts($fixture->electionId)['ballots'], 'Counted from the Vote activities once votes no longer say who voted');
    foreach (CRM_Elections_BAO_Election::getTurnout($fixture->electionId) as $row) {
      $this->assertNull($row['ballots'], $row['name'] . ' cannot be counted once anonymised');
    }
  }

  public function testRefusedMoveOfAPositionLeavesTheOthersWhereTheyAre() {
    $election = $this->inactiveElection();
    foreach (['Chair', 'Secretary', 'Treasurer'] as $i => $name) {
      civicrm_api3('ElectionPosition', 'create', ['election_id' => $election['id'], 'name' => $name, 'quantity' => 1, 'sortorder' => $i + 1]);
    }
    $before = $this->positionsInOrder($election['id']);
    $election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $election);
    $this->callAPISuccess('Election', 'create', ['id' => $election['id'], 'is_visible' => 1] + $election);
    $last = civicrm_api3('ElectionPosition', 'getsingle', ['election_id' => $election['id'], 'name' => 'Treasurer']);
    try {
      \Civi\Api4\ElectionPosition::update(FALSE)->addWhere('id', '=', $last['id'])->addValue('sortorder', 1)->execute();
      $this->fail('Moving a position once the election has started must be refused');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('This election is active', $e->getMessage());
    }
    $this->assertSame($before, $this->positionsInOrder($election['id']), 'The others were not shuffled by the refused move');
    $orders = array_map('intval', array_column(civicrm_api3('ElectionPosition', 'get', ['election_id' => $election['id'], 'options' => ['limit' => 0]])['values'], 'sortorder'));
    sort($orders);
    $this->assertSame([1, 2, 3], $orders);
  }

  /**
   * An ordinary member (can take part in elections, is not an administrator) must not be able to read
   * how anybody voted, or the other election tables, through the APIs.
   */
  public function testMembersCannotReadBallotsThroughTheApis() {
    $fixture = CRM_Elections_Test_CouncilFixture::create()->playUntil(CRM_Elections_Test_CouncilFixture::STAGE_VOTING);
    $this->assertGreaterThan(0, CRM_Elections_BAO_Election::getCounts($fixture->electionId)['votes']);

    $permissionClass = CRM_Core_Config::singleton()->userPermissionClass;
    $original = $permissionClass->permissions ?? NULL;
    $permissionClass->permissions = ['view Elections', 'access AJAX API', 'access uploaded files', 'profile view', 'profile edit'];
    try {
      foreach (['ElectionVote', 'ElectionResult', 'ElectionNomination', 'ElectionNominationSeconder', 'ElectionPosition', 'Election', 'ElectionAudit'] as $entity) {
        if ($entity !== 'ElectionAudit') {
          // (The audit log has no APIv3 entity.)
          try {
            civicrm_api3($entity, 'get', ['check_permissions' => 1, 'options' => ['limit' => 1]]);
            $this->fail("APIv3 $entity.get must be refused to a member");
          }
          catch (CRM_Core_Exception $e) {
            $this->assertStringContainsString('permission', strtolower($e->getMessage()), "APIv3 $entity.get");
          }
        }
        try {
          civicrm_api4($entity, 'get', ['checkPermissions' => TRUE, 'limit' => 1]);
          $this->fail("APIv4 $entity.get must be refused to a member");
        }
        catch (\Civi\API\Exception\UnauthorizedException $e) {
          $this->assertTrue(TRUE);
        }
      }
    }
    finally {
      $permissionClass->permissions = $original;
    }
  }

  /**
   * A person with "manage Election candidates" and not "administer Elections" may read elections, positions and
   * nominations (for the candidates lists) and add candidates through the form, but change nothing through the API,
   * and read no ballots, results or audit entries.
   */
  public function testAPersonWhoManagesCandidatesOnlyMayReadButNotChangeElections() {
    $election = $this->createElection(['is_visible' => 0, 'is_deleted' => 0]);
    $permissionClass = CRM_Core_Config::singleton()->userPermissionClass;
    $original = $permissionClass->permissions ?? NULL;
    $permissionClass->permissions = ['access CiviCRM', 'manage Election candidates', 'view Elections', 'access AJAX API', 'view all contacts'];
    try {
      $this->assertTrue(canManageElectionCandidates());
      $this->assertFalse(isElectionAdmin());
      $this->assertTrue(CRM_Elections_Helper_Frame::isCandidatesOnly());
      $this->assertStringContainsString('civicrm/elections/candidate-list', CRM_Elections_Helper_Frame::managerUrl());
      foreach (['Election', 'ElectionPosition', 'ElectionNomination'] as $entity) {
        civicrm_api4($entity, 'get', ['checkPermissions' => TRUE, 'limit' => 1]);
      }
      foreach ([['Election', 'update', ['where' => [['id', '=', $election['id']]], 'values' => ['name' => 'Renamed']]], ['Election', 'delete', ['where' => [['id', '=', $election['id']]]]], ['ElectionPosition', 'create', ['values' => ['election_id' => $election['id'], 'name' => 'Chair', 'quantity' => 1]]], ['ElectionNomination', 'update', ['where' => [['id', '>', 0]], 'values' => ['is_eligible_candidate' => 0]]]] as [$entity, $action, $params]) {
        try {
          civicrm_api4($entity, $action, ['checkPermissions' => TRUE] + $params);
          $this->fail("APIv4 $entity.$action must be refused to a person who manages candidates only");
        }
        catch (\Civi\API\Exception\UnauthorizedException $e) {
          $this->assertTrue(TRUE);
        }
      }
      foreach (['ElectionVote', 'ElectionResult', 'ElectionAudit'] as $entity) {
        try {
          civicrm_api4($entity, 'get', ['checkPermissions' => TRUE, 'limit' => 1]);
          $this->fail("APIv4 $entity.get must be refused to a person who manages candidates only");
        }
        catch (\Civi\API\Exception\UnauthorizedException $e) {
          $this->assertTrue(TRUE);
        }
      }
      $this->assertSame('Renamed' === civicrm_api4('Election', 'get', ['checkPermissions' => FALSE, 'where' => [['id', '=', $election['id']]]])->first()['name'], FALSE);
    }
    finally {
      $permissionClass->permissions = $original;
    }
    // An administrator still sees the usual frame.
    $permissionClass->permissions = ['access CiviCRM', 'administer Elections'];
    try {
      $this->assertFalse(CRM_Elections_Helper_Frame::isCandidatesOnly());
      $this->assertStringContainsString('civicrm/elections/manage', CRM_Elections_Helper_Frame::managerUrl());
    }
    finally {
      $permissionClass->permissions = $original;
    }
  }

  /**
   * The back end list pages (Afform routes under civicrm/elections/) are checked against their own permissions, not
   * the parent route's "view Elections or a personal link", so a person without them is refused by the route.
   */
  public function testTheListPagesAreGuardedByTheirOwnPermissions() {
    // Rebuild the routes. CiviCRM 6.19 has Civi::router() and deprecates CRM_Core_Menu::store(); 6.16 has only store().
    if (method_exists('Civi', 'router')) {
      Civi::router()->clear()->rebuild();
    }
    else {
      CRM_Core_Menu::store();
    }
    $expected = [
      'civicrm/elections/manage' => [['access CiviCRM', 'administer Elections'], 'and'],
      'civicrm/elections/position-list' => [['access CiviCRM', 'administer Elections'], 'and'],
      'civicrm/elections/audit-log' => [['access CiviCRM', 'administer Elections'], 'and'],
      'civicrm/elections/candidate-list' => [['administer Elections', 'manage Election candidates'], 'or'],
    ];
    foreach ($expected as $path => $arguments) {
      $item = CRM_Core_Menu::get($path);
      $this->assertSame(['CRM_Core_Permission', 'checkMenu'], $item['access_callback'], $path);
      $this->assertSame($arguments, $item['access_arguments'], $path);
    }
    // The front end routes keep the check that allows personal links.
    $this->assertSame(['CRM_Elections_Permission', 'check'], CRM_Core_Menu::get('civicrm/elections/view')['access_callback']);
  }

}
