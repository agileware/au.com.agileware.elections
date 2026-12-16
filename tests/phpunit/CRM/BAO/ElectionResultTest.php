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
   * Test that an STV position elects a minority candidate with a quota.
   */
  public function testStvCountForPositionWithMultipleSeats() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
      'counting_method' => CRM_Elections_BAO_ElectionPosition::$COUNTING_STV,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 4, 4);
    $firstCandidate  = $members['candidates'][0];
    $secondCandidate = $members['candidates'][1];
    $thirdCandidate  = $members['candidates'][2];
    $fourthCandidate = $members['candidates'][3];

    $voters = $this->getVoters(10);

    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    for ($i = 0; $i < 6; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $firstCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(2, $secondCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(3, $thirdCandidate['id']);
      $memberVotes[$voters[$i]][] = $this->recordVote(4, $fourthCandidate['id']);
    }
    for ($i = 6; $i < 9; $i++) {
      $memberVotes[$voters[$i]][] = $this->recordVote(1, $thirdCandidate['id']);
    }
    $memberVotes[$voters[9]][] = $this->recordVote(1, $fourthCandidate['id']);
    $memberVotes[$voters[9]][] = $this->recordVote(2, $thirdCandidate['id']);
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);
    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_STV);

    $this->assertRank($firstCandidate['id'], $this->electionPosition['id'], 1);
    $this->assertRank($thirdCandidate['id'], $this->electionPosition['id'], 2);
    $this->assertRank($secondCandidate['id'], $this->electionPosition['id'], 3);
    $this->assertRank($fourthCandidate['id'], $this->electionPosition['id'], 4);

    $record = json_decode($this->getElectionPositionById($this->electionPosition['id'])['count_record'], TRUE);
    $this->assertEquals([2, 4, 10], [$record['seats'], $record['quota'], $record['ballots']]);
    $this->assertSame('first', $record['counts'][0]['type']);
    $this->assertSame('ok', CRM_Elections_Helper_Integrity::verify($this->election['id'])['status']);

    $results = CRM_Elections_BAO_ElectionResult::getResultsAndSummary($this->election['id']);
    $steps = $results[$this->electionPosition['id']]['count_steps']['steps'];
    $this->assertSame('First choices', $steps[0]['title']);
    $this->assertCount(4, $steps[0]['rows']);

    CRM_Core_DAO::executeQuery('UPDATE civicrm_election_position SET count_record = REPLACE(count_record, \'"quota":4\', \'"quota":5\') WHERE id = %1', [1 => [$this->electionPosition['id'], 'Integer']]);
    $this->assertSame('mismatch', CRM_Elections_Helper_Integrity::verify($this->election['id'])['status'], 'A changed count record is found.');
  }

  /**
   * Test that an STV position with as many seats as candidates elects them all.
   */
  public function testStvCountWithEqualCandidatesAndSeats() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
      'counting_method' => CRM_Elections_BAO_ElectionPosition::$COUNTING_STV,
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
   * A ranking that includes someone who is not on the count moves to the next choice, as in instant-runoff.
   */
  public function testStvCountClosesGapsLeftByPeopleNotOnTheCount() {
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 1,
      'counting_method' => CRM_Elections_BAO_ElectionPosition::$COUNTING_STV,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 4, 4);
    [$first, $second, $third, $withdrawn] = $members['candidates'];

    $voters = $this->getVoters(10);
    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    foreach ($voters as $index => $voter) {
      if ($index < 4) {
        $memberVotes[$voter][] = $this->recordVote(1, $first['id']);
      }
      elseif ($index < 6) {
        $memberVotes[$voter][] = $this->recordVote(1, $second['id']);
      }
      elseif ($index < 9) {
        $memberVotes[$voter][] = $this->recordVote(1, $withdrawn['id']);
        $memberVotes[$voter][] = $this->recordVote(2, $second['id']);
      }
      else {
        $memberVotes[$voter][] = $this->recordVote(1, $third['id']);
      }
    }
    $this->addMemberVotes($memberVotes);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_election_nomination SET has_accepted_nomination = 0 WHERE id = %1', [1 => [$withdrawn['id'], 'Integer']]);
    $this->election = $this->generateElectionResults($this->election);

    $this->assertRank($second['id'], $this->electionPosition['id'], 1);
    $this->assertRank($first['id'], $this->electionPosition['id'], 2);
  }

  /**
   * A "Most votes win" election counts ticks, whatever the position's counting method says.
   */
  public function testStvCountIsIgnoredWhenMostVotesWin() {
    $this->election['voting_method'] = CRM_Elections_VotingMethod::PLURALITY;
    $this->callAPISuccess('Election', 'create', $this->election);
    $this->electionPosition = $this->createElectionPosition($this->election, [
      'quantity' => 2,
      'counting_method' => CRM_Elections_BAO_ElectionPosition::$COUNTING_STV,
    ]);
    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_NOMINATION_IN_PROGRESS, $this->election);
    $members = $this->createNominationForResults($this->electionPosition['id'], 3, 3);
    [$first, $second, $third] = $members['candidates'];

    $voters = $this->getVoters(4);
    $memberVotes = $voters['memberVotes'];
    $voters = $voters['voters'];
    $this->addMembersInElectionGroup($voters, $this->election);

    $this->election = $this->editElectionByState(api_v3_ElectionBaseTestCase::$ELECTION_VOTING_IN_PROGRESS, $this->election);
    foreach ($voters as $index => $voter) {
      foreach ($index < 3 ? [$first, $second] : [$third] as $ticked) {
        $memberVotes[$voter][] = $this->recordVote(1, $ticked['id']);
      }
    }
    $this->addMemberVotes($memberVotes);
    $this->election = $this->generateElectionResults($this->election);

    $this->assertElectionPositionStatus(CRM_Elections_BAO_Election::$RESULTS_MOST_VOTES);
    $this->assertRank($first['id'], $this->electionPosition['id'], 1);
    $this->assertRank($second['id'], $this->electionPosition['id'], 1);
    $this->assertRank($third['id'], $this->electionPosition['id'], 2);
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
