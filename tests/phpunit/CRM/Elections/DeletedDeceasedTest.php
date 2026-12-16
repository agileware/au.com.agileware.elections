<?php

use CRM_Elections_Test_CouncilFixture as Council;

/**
 * A contact who is deleted (in the trash) or marked deceased cannot vote, nominate or stand, even while
 * they are still listed in the election's groups.
 *
 * @group headless
 */
class CRM_Elections_DeletedDeceasedTest extends api_v3_ElectionBaseTestCase {

  public static function states(): array {
    return ['deleted' => ['deleted'], 'deceased' => ['deceased']];
  }

  private function mark($contactId, $state) {
    if ($state === 'deleted') {
      civicrm_api3('Contact', 'delete', ['id' => $contactId]);
    }
    else {
      civicrm_api3('Contact', 'create', ['id' => $contactId, 'is_deceased' => 1]);
    }
  }

  private function refused(callable $change, $needle) {
    try {
      $change();
    }
    catch (\Throwable $e) {
      $this->assertStringContainsStringIgnoringCase($needle, $e->getMessage());
      return;
    }
    $this->fail('Expected a refusal containing: ' . $needle);
  }

  /**
   * @dataProvider states
   */
  public function testTheyAreNotEligibleAndAreNotCounted($state) {
    $fixture = Council::create();
    $election = findElectionById($fixture->electionId);
    $voter = $fixture->id('V01');
    $before = CRM_Elections_Helper_Eligibility::countContactsInGroups($election->allowed_groups);
    $this->assertTrue(CRM_Elections_Helper_Eligibility::canVote($fixture->electionId, $voter));

    $this->mark($voter, $state);

    $this->assertFalse(CRM_Elections_Helper_Eligibility::canVote($fixture->electionId, $voter));
    $this->assertFalse(CRM_Elections_Helper_Eligibility::canNominate($fixture->electionId, $voter));
    $this->assertFalse(CRM_Elections_Helper_Eligibility::canBeNominated($fixture->electionId, $voter));
    $this->assertSame($before - 1, CRM_Elections_Helper_Eligibility::countContactsInGroups($election->allowed_groups));
    // Everyone else is unaffected.
    $this->assertTrue(CRM_Elections_Helper_Eligibility::canVote($fixture->electionId, $fixture->id('V02')));
  }

  /**
   * @dataProvider states
   */
  public function testTheyCannotNominateOrBeNominated($state) {
    $fixture = Council::create();
    $position = $fixture->positions['President'];
    $this->mark($fixture->id('V01'), $state);
    $this->mark($fixture->id('N02'), $state);

    $this->refused(function () use ($fixture, $position) {
      CRM_Elections_Helper_Process::nominate($fixture->electionId, $position, $fixture->id('N01'), $fixture->id('V01'));
    }, 'cannot nominate in this election');
    $this->refused(function () use ($fixture, $position) {
      CRM_Elections_Helper_Process::nominate($fixture->electionId, $position, $fixture->id('N02'), $fixture->id('V02'));
    }, 'can stand in this election');
    $this->refused(function () use ($fixture, $position) {
      CRM_Elections_BAO_ElectionNomination::addCandidate($position, $fixture->id('N02'));
    }, 'can stand in this election');
  }

  /**
   * @dataProvider states
   */
  public function testTheyCannotVote($state) {
    $fixture = Council::create()->playUntil(Council::STAGE_ADVERTISE);
    $fixture->moveToStage(Council::STAGE_VOTING);
    $nomination = $fixture->nominations['President|N01'];
    $this->mark($fixture->id('V01'), $state);

    $this->refused(function () use ($fixture, $nomination) {
      CRM_Elections_Helper_Process::vote($fixture->electionId, $fixture->id('V01'), [$nomination => 1]);
    }, 'cannot vote in this election');
    $this->assertFalse(CRM_Elections_Helper_Eligibility::hasVoted($fixture->electionId, $fixture->id('V01')));
    // The same ballot from someone else is accepted.
    CRM_Elections_Helper_Process::vote($fixture->electionId, $fixture->id('V02'), [$nomination => 1]);
    $this->assertTrue(CRM_Elections_Helper_Eligibility::hasVoted($fixture->electionId, $fixture->id('V02')));
  }

  public function testANomineeMarkedDeceasedCannotAccept() {
    $fixture = Council::create();
    $position = $fixture->positions['President'];
    foreach (['V01', 'V02'] as $nominator) {
      $result = CRM_Elections_Helper_Process::nominate($fixture->electionId, $position, $fixture->id('N01'), $fixture->id($nominator));
    }
    $this->mark($fixture->id('N01'), 'deceased');

    $this->refused(function () use ($fixture, $result) {
      CRM_Elections_Helper_Process::accept($result['nomination_id'], $fixture->id('N01'));
    }, 'can stand in this election');
  }

  /**
   * @dataProvider states
   */
  public function testTheNomineeSearchDoesNotOfferThem($state) {
    $fixture = Council::create();
    $nominee = $fixture->id('N01');
    $session = CRM_Core_Session::singleton();
    $previous = $session->get('userID');
    $session->set('userID', $fixture->id('V01'));
    try {
      $search = function () use ($fixture, $nominee) {
        $found = civicrm_api3('ElectionNominee', 'getlist', ['election_id' => $fixture->electionId, 'input' => 'Nominee', 'page_num' => 1, 'id' => $nominee]);
        return in_array($nominee, array_column($found['values'], 'id'));
      };
      $this->assertTrue($search());
      $this->mark($nominee, $state);
      $this->assertFalse($search());
    }
    finally {
      $session->set('userID', $previous);
    }
  }

}
