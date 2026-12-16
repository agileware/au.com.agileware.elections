<?php

use CRM_Elections_ExtensionUtil as E;
use Civi\Test\HeadlessInterface;
use Civi\Test\HookInterface;
use Civi\Test\TransactionalInterface;

/**
 * @group headless
 */
class CRM_BAO_ElectionResultTest extends api_v3_ElectionBaseTestCase {

  private $election;
  private $electionPosition;

  public function setUp(): void {
    parent::setUp();
    $this->election = $this->createElection([
      'is_visible' => 1,
      'is_deleted' => 0,
    ]);
  }

  /**
   * Test that a correct result status is set of election position for no nominations.
   */
  public function testNoNominationsForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_NO_NOMINATIONS);
  }

  /**
   * Test that a correct result status is set of election position (Multiple Seats) for single candidate.
   */
  public function testSingleCandidateForPositionWithMultipleSeats() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 1, 1);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_MORE_SEATS);
    $candidateOne = $members['candidates'][0];
    $this->assertRank($candidateOne['id'], $this->electionPosition['id'], 1);
  }

  /**
   * Test that a correct result status is set of election position (Multiple Seats) for equal candidates.
   */
  public function testEqualCandidatesForPositionWithMultipleSeats() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 2, 2);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_EQUAL_SEATS);
    foreach ($members['candidates'] as $candidate) {
      $this->assertRank($candidate['id'], $this->electionPosition['id'], 1);
    }
  }

  /**
   * Test that a correct result status is set of election position for no candidates.
   */
  public function testNoCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $this->createNominationForResults($this->electionPosition['id']);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_NO_NOMINATIONS);
  }

  /**
   * Test that a correct result status is set of election position for single candidate.
   */
  public function testSingleCandidateForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 1, 1);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_EQUAL_SEATS);
    $candidateOne = $members['candidates'][0];
    $this->assertRank($candidateOne['id'], $this->electionPosition['id'], 1);
  }

  /**
   * Test that a correct result status is set of election position when there is majority between two candidates.
   */
  public function testMajorityBetweenTwoCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 2, 2);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $voters = $this->getVoters(5);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);

    for ($i = 0; $i < 3; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
    }
    for ($i = 3; $i < 5; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
    }

    $this->addMemberVotes($memberVotes);

    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_MAJORITY);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 2);
  }

  /**
   * Test that a correct result status is set of election position when there is a majority after one elimination between three candidates.
   */
  public function testMajorityAfterEliminationBetweenThreeCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 3, 3);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 5; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
    }
    for ($i = 5; $i < 7; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
    }
    for ($i = 7; $i < 10; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $thirdCandidate['id']);
    }
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_MAJORITY);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 3);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 2);
  }

  /**
   * Test that a correct result status is set of election position when there is tie between three candidates after one elimination.
   */
  public function testTieAfterEliminationBetweenThreeCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 3, 3);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 5; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
    }
    for ($i = 5; $i < 7; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
    }
    for ($i = 7; $i < 10; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $thirdCandidate['id']);
    }
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_NO_MAJORITY);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 3);
  }

  /**
   * Test that a correct result status is set of election position when there is majority between four candidates.
   */
  public function testMajorityBetweenFourCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 4, 4);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];
    $fourthCandidate = $members['candidates'][3];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 6; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 6; $i < 10; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_MAJORITY);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 2);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 3);
    $this->assertRank($fourthCandidate['id'], $this->electionPosition['id'], 3);
  }

  /**
   * Test that a correct result status is set of election position when there is equal number of  seats after one elimination.
   */
  public function testEqualSeatsAfterEliminationBetweenThreeCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 3, 3);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 5; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
    }
    for ($i = 5; $i < 7; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
    }
    for ($i = 7; $i < 10; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $thirdCandidate['id']);
    }
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_EQUAL_SEATS);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 3);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 2);
  }

  /**
   * Test that a correct result status is set of election position when there is majority after first elimination between four candidates.
   */
  public function testMajorityAfterEliminationBetweenFourCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 4, 4);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];
    $fourthCandidate = $members['candidates'][3];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 5; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 5; $i < 7; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 7; $i < 9; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 9; $i < 10; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $fourthCandidate['id']);
    }
    $this->addMemberVotes($memberVotes);

    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_MAJORITY);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 2);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 2);
    $this->assertRank($fourthCandidate['id'], $this->electionPosition['id'], 4);
  }

  /**
   * Test that a correct result status is set of election position when there is majority after first elimination between four candidates.
   */
  public function testEqualSeatsAfterTwoEliminationBetweenFourCandidatesForPosition() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 4, 4);
    $winnerCandidate = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];
    $fourthCandidate = $members['candidates'][3];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 3; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 3; $i < 6; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 6; $i < 8; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 8; $i < 10; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $winnerCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $fourthCandidate['id']);
    }
    $this->addMemberVotes($memberVotes);

    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_EQUAL_SEATS);

    $this->assertRank($winnerCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 4);
    $this->assertRank($fourthCandidate['id'], $this->electionPosition['id'], 3);
  }

  /**
   * Anonymising must not stop results being calculated for later positions.
   */
  public function testAnonymizeVotesWithMultiplePositions() {
    $this->election['anonymize_votes'] = 1;
    $this->callAPISuccess('Election', 'create', $this->election);

    $positions = [
      $this->createElectionPosition($this->election, ['name' => 'President']),
      $this->createElectionPosition($this->election, ['name' => 'Treasurer']),
    ];
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $candidates = [];
    foreach ($positions as $position) {
      $members = $this->createNominationForResults($position['id'], 2, 2);
      $candidates[$position['id']] = $members['candidates'];
    }
    $voters = $this->getVoters(5);
    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    foreach ($voters as $voter) {
      foreach ($candidates as $positionCandidates) {
        $memberVotes[$voter][] = $this->recordVote(1, $positionCandidates[0]['id']);
        $memberVotes[$voter][] = $this->recordVote(2, $positionCandidates[1]['id']);
      }
    }
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);

    foreach ($positions as $position) {
      $status = $this->getElectionPositionById($position['id'])['result_status'];
      $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_MAJORITY, $status, 'Every position gets a result.');
      $this->assertRank($candidates[$position['id']][0]['id'], $position['id'], 1);
    }
    $this->assertEquals(0, CRM_Core_DAO::singleValueQuery('SELECT COUNT(*) FROM civicrm_election_vote WHERE member_id IS NOT NULL'));
  }

  /**
   * With "Limit each person to one position" on, the winner of an earlier position (by ballot order)
   * is excluded from the count of a later one: their votes there are never counted, so the remaining
   * candidate wins unopposed, and the results display names the earlier position instead of a rank.
   */
  public function testLimitOnePositionPerPersonExcludesTheWinnerFromALaterPosition() {
    $this->election['limit_one_position_per_person'] = 1;
    $this->election = $this->callAPISuccess('Election', 'create', $this->election)['values'][$this->election['id']];

    $president = $this->createElectionPosition($this->election, ['name' => 'President', 'sortorder' => 1]);
    $secretary = $this->createElectionPosition($this->election, ['name' => 'Secretary', 'sortorder' => 2]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);

    $presidentMembers = $this->createNominationForResults($president['id'], 2, 2);
    [$winner, $loser] = $presidentMembers['candidates'];

    // The president-elect also stands for Secretary, against someone else.
    $secretaryWinnerNomination = $this->callAPISuccess('ElectionNomination', 'create', ['member_nominee' => $winner['member_nominee'], 'election_position_id' => $secretary['id']]);
    $this->makeCandidate($secretaryWinnerNomination['id']);
    $secretaryOther = $this->createNominationForResults($secretary['id'], 1, 1)['candidates'][0];

    $voters = $this->getVoters(3);
    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);

    foreach ($voters as $voter) {
      // President: a clear majority for $winner.
      $memberVotes[$voter][] = $this->recordVote(1, $winner['id']);
      $memberVotes[$voter][] = $this->recordVote(2, $loser['id']);
      // Secretary: every voter ranks the soon-to-be president-elect first.
      $memberVotes[$voter][] = $this->recordVote(1, $secretaryWinnerNomination['id']);
      $memberVotes[$voter][] = $this->recordVote(2, $secretaryOther['id']);
    }
    $this->addMemberVotes($memberVotes);

    $this->election = $this->generateElectionResults($this->election);

    $presidentPosition = $this->getElectionPositionById($president['id']);
    $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_MAJORITY, $presidentPosition['result_status']);
    $this->assertRank($winner['id'], $president['id'], 1);

    // The president-elect's votes for Secretary never counted: $secretaryOther wins unopposed.
    $secretaryPosition = $this->getElectionPositionById($secretary['id']);
    $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_EQUAL_SEATS, $secretaryPosition['result_status']);
    $this->assertRank($secretaryOther['id'], $secretary['id'], 1);
    $this->assertEquals(0, $this->callAPISuccessGetCount('ElectionResult', ['election_position_id' => $secretary['id'], 'election_nomination_id' => $secretaryWinnerNomination['id']]), 'No rank is recorded for the excluded candidate');

    $results = CRM_Elections_BAO_ElectionResult::getResultsAndSummary($this->election['id'], TRUE);
    $excluded = NULL;
    foreach ($results[$secretary['id']]['candidates'] as $candidate) {
      if ((int) $candidate['member_nominee'] === (int) $winner['member_nominee']) {
        $excluded = $candidate;
      }
    }
    $this->assertNotNull($excluded, 'The excluded candidate still appears in the candidate list');
    $this->assertSame('President', $excluded['elected_elsewhere']);
    $this->assertArrayNotHasKey('is_winner', $excluded);
    $this->assertArrayNotHasKey('is_tied', $excluded);
  }

  /**
   * A tie is not an election (nobody is chosen over the others), so a tied candidate is still counted
   * for a position counted after it.
   */
  public function testLimitOnePositionPerPersonDoesNotExcludeATiedCandidate() {
    $this->election['limit_one_position_per_person'] = 1;
    $this->election = $this->callAPISuccess('Election', 'create', $this->election)['values'][$this->election['id']];

    $president = $this->createElectionPosition($this->election, ['name' => 'President', 'sortorder' => 1]);
    $secretary = $this->createElectionPosition($this->election, ['name' => 'Secretary', 'sortorder' => 2]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);

    $presidentMembers = $this->createNominationForResults($president['id'], 2, 2);
    [$candidateA, $candidateB] = $presidentMembers['candidates'];

    $secretaryNomination = $this->callAPISuccess('ElectionNomination', 'create', ['member_nominee' => $candidateA['member_nominee'], 'election_position_id' => $secretary['id']]);
    $this->makeCandidate($secretaryNomination['id']);
    $secretaryOther = $this->createNominationForResults($secretary['id'], 1, 1)['candidates'][0];

    $voters = $this->getVoters(4);
    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);

    for ($i = 0; $i < 2; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $candidateA['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $candidateB['id']);
    }
    for ($i = 2; $i < 4; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $candidateB['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $candidateA['id']);
    }
    foreach ($voters as $voter) {
      $memberVotes[$voter][] = $this->recordVote(1, $secretaryNomination['id']);
      $memberVotes[$voter][] = $this->recordVote(2, $secretaryOther['id']);
    }
    $this->addMemberVotes($memberVotes);

    $this->election = $this->generateElectionResults($this->election);

    $presidentPosition = $this->getElectionPositionById($president['id']);
    $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_NO_MAJORITY, $presidentPosition['result_status']);

    $secretaryPosition = $this->getElectionPositionById($secretary['id']);
    $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_MAJORITY, $secretaryPosition['result_status']);
    $this->assertRank($secretaryNomination['id'], $secretary['id'], 1);
  }

  /**
   * When everyone nominated for a position has already been elected to an earlier one, there is nobody
   * left to count: a status says so, distinct from nobody having stood at all.
   */
  public function testLimitOnePositionPerPersonWithNoCandidatesLeftForAPosition() {
    $this->election['limit_one_position_per_person'] = 1;
    $this->election = $this->callAPISuccess('Election', 'create', $this->election)['values'][$this->election['id']];

    $president = $this->createElectionPosition($this->election, ['name' => 'President', 'sortorder' => 1]);
    $secretary = $this->createElectionPosition($this->election, ['name' => 'Secretary', 'sortorder' => 2]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);

    $presidentMembers = $this->createNominationForResults($president['id'], 2, 2);
    [$winner, $loser] = $presidentMembers['candidates'];
    $secretaryNomination = $this->callAPISuccess('ElectionNomination', 'create', ['member_nominee' => $winner['member_nominee'], 'election_position_id' => $secretary['id']]);
    $this->makeCandidate($secretaryNomination['id']);

    $voters = $this->getVoters(3);
    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);

    foreach ($voters as $voter) {
      $memberVotes[$voter][] = $this->recordVote(1, $winner['id']);
      $memberVotes[$voter][] = $this->recordVote(2, $loser['id']);
      $memberVotes[$voter][] = $this->recordVote(1, $secretaryNomination['id']);
    }
    $this->addMemberVotes($memberVotes);

    $this->election = $this->generateElectionResults($this->election);

    $secretaryPosition = $this->getElectionPositionById($secretary['id']);
    $this->assertEquals(CRM_Elections_BAO_Election::$RESULTS_ALL_ELECTED_ELSEWHERE, $secretaryPosition['result_status']);
    $this->assertEquals(0, $this->callAPISuccessGetCount('ElectionResult', ['election_position_id' => $secretary['id']]));
  }

  /**
   * Off by default: the same person can be elected to more than one position.
   */
  public function testWithoutLimitOnePositionPerPersonTheSamePersonCanWinTwoPositions() {
    $president = $this->createElectionPosition($this->election, ['name' => 'President', 'sortorder' => 1]);
    $secretary = $this->createElectionPosition($this->election, ['name' => 'Secretary', 'sortorder' => 2]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);

    $winner = $this->createNominationForResults($president['id'], 1, 1)['candidates'][0];
    $secretaryNomination = $this->callAPISuccess('ElectionNomination', 'create', ['member_nominee' => $winner['member_nominee'], 'election_position_id' => $secretary['id']]);
    $this->makeCandidate($secretaryNomination['id']);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    $this->election = $this->generateElectionResults($this->election);

    $this->assertRank($winner['id'], $president['id'], 1);
    $this->assertRank($secretaryNomination['id'], $secretary['id'], 1);
  }

  public function recordVote($rank, $nominationId) {
    return [
      'rank'                   => $rank,
      'election_nomination_id' => $nominationId,
    ];
  }

  public function createNominationForResults($positionId, $nominationsCount = 1, $candidatesCount = 0) {
    $members = [
      'nominations' => [],
      'candidates'  => [],
    ];
    while ($nominationsCount > 0) {
      $nominee = $this->individualCreate([
        'first_name' => 'Candidate',
        'last_name'  => '#' . $nominationsCount,
      ]);
      $params = [
        'member_nominee'       => $nominee,
        'election_position_id' => $positionId,
      ];
      $isCandidate = FALSE;
      if ($candidatesCount > 0) {
        $params['is_eligible_candidate']   = 1;
        $params['has_accepted_nomination'] = 1;
        $candidatesCount--;
        $isCandidate = TRUE;
      }
      $member = $this->callAPISuccess('ElectionNomination', 'create', $params);
      $member = $member['values'][$member['id']];
      if ($isCandidate) {
        $members['candidates'][] = $member;
      }
      else {
        $members['nominations'][] = $member;
      }
      $nominationsCount--;
    }
    return $members;
  }

  public function assertElectionPositionStatus($resultStatus) {
    $this->electionPosition = $this->getElectionPositionById($this->electionPosition['id']);
    $this->election = $this->getElectionById($this->election['id']);
    $this->assertEquals(1, $this->election['has_results_generated'], 'Election results failed to generate.');
    $this->assertEquals($resultStatus, $this->electionPosition['result_status'], 'Election position result status is not right.');
  }

  public function addMemberVotes($memberVotes) {
    foreach ($memberVotes as $memberId => $votes) {
      $addVotesParams = [
        'member_id'   => $memberId,
        'election_id' => $this->election['id'],
        'votes'       => $votes,
      ];
      civicrm_api3('ElectionVote', 'addvotes', $addVotesParams);
    }
  }

  public function getVoters($n = 5) {
    $voters = [];
    $memberVotes = [];
    while ($n > 0) {
      $n--;
      $voterId = $this->individualCreate([
        'first_name' => 'Voter',
        'last_name'  => '#' . $n,
      ]);
      $voters[] = $voterId;
      $memberVotes[$voterId] = [];
    }
    return [
      'voters' => $voters,
      'memberVotes' => $memberVotes,
    ];
  }

  /**
   * Assert rank of a nomination for given position.
   *
   * @param $nominationId
   * @param $positionId
   * @param $rank
   */
  public function assertRank($nominationId, $positionId, $rank) {
    $this->callAPISuccess('ElectionResult', 'getsingle', [
      'rank'                     => $rank,
      'election_position_id'     => $positionId,
      'election_nomination_id'   => $nominationId,
    ]);
  }

}
