<?php

use PHPUnit\Framework\TestCase;

/**
 * Hand-counted scenarios for the STV count.
 */
class CRM_Elections_Helper_StvCountTest extends TestCase {

  const A = 1;
  const B = 2;
  const C = 3;
  const D = 4;
  const E = 5;

  /**
   * A minority with a quota of first preferences wins a seat.
   */
  public function testMinorityWinsSeat() {
    $ballots = array_merge(
      $this->ballots(6, [self::A, self::B, self::C, self::D]),
      $this->ballots(3, [self::C]),
      $this->ballots(1, [self::D, self::C])
    );
    $result = $this->runCount(2, [self::A, self::B, self::C, self::D], $ballots);

    $this->assertEquals(4, $result['quota']);
    $this->assertEquals([self::A, self::C], $result['elected']);
    $this->assertEquals([self::D], $result['excluded']);
    $this->assertEquals([self::B], $result['continuing']);
    $this->assertSame([], $result['tied']);
  }

  /**
   * Surplus ballots move at a reduced transfer value, and the votes each
   * candidate receives are truncated. B, C and D then tie on 2 votes, and B
   * is excluded for having the fewest at the first count.
   */
  public function testSurplusTransferIsTruncated() {
    $ballots = array_merge(
      $this->ballots(5, [self::A, self::B]),
      $this->ballots(2, [self::A, self::C]),
      $this->ballots(2, [self::C]),
      $this->ballots(2, [self::D]),
      $this->ballots(1, [self::E])
    );
    $result = $this->runCount(3, [self::A, self::B, self::C, self::D, self::E], $ballots);

    $this->assertEquals(4, $result['quota']);
    $this->assertEquals(self::A, $result['elected'][0]);
    $this->assertEqualsCanonicalizing([self::A, self::C, self::D], $result['elected']);
    $this->assertEquals([self::E, self::B], $result['excluded']);
    $this->assertSame([], $this->draws($result), 'Ordering tied winners needs no draw.');
  }

  /**
   * The largest surplus is distributed first, so C is elected before D.
   */
  public function testLargestSurplusIsDistributedFirst() {
    $ballots = array_merge(
      $this->ballots(11, [self::A, self::C]),
      $this->ballots(9, [self::B, self::D]),
      $this->ballots(1, [self::D])
    );
    $result = $this->runCount(4, [self::A, self::B, self::C, self::D, self::E], $ballots);

    $this->assertEquals(5, $result['quota']);
    $this->assertEquals([self::A, self::B, self::C, self::D], $result['elected']);
    $this->assertEquals([self::E], $result['continuing']);
  }

  /**
   * An excluded candidate's ballots move one transfer value at a time. C is
   * elected by the first transfer, so the second one skips C and goes to D.
   */
  public function testExclusionTransfersEachValueSeparately() {
    $ballots = array_merge(
      $this->ballots(9, [self::A, self::B, self::C, self::D]),
      $this->ballots(2, [self::B, self::C]),
      $this->ballots(5, [self::C]),
      $this->ballots(4, [self::D]),
      $this->ballots(4, [self::E])
    );
    $result = $this->runCount(3, [self::A, self::B, self::C, self::D, self::E], $ballots);

    $this->assertEquals(7, $result['quota']);
    $this->assertEquals([self::A, self::C, self::D], $result['elected']);
    $this->assertEquals([self::B], $result['excluded']);
    $this->assertEquals([self::E], $result['continuing']);
  }

  /**
   * Preferences after a break in numbering are ignored, and ballots without a
   * first preference are informal.
   */
  public function testBallotsStopAtFirstGap() {
    $ballots = array_merge(
      $this->ballots(4, [self::A]),
      [[1 => self::B, 3 => self::C], [1 => self::B, 3 => self::C]],
      $this->ballots(3, [self::C]),
      [[], [2 => self::A]]
    );
    $result = $this->runCount(1, [self::A, self::B, self::C], $ballots);

    $this->assertEquals(5, $result['quota']);
    $this->assertEquals([self::A], $result['elected']);
    $this->assertEquals([self::B], $result['excluded']);
  }

  /**
   * A tie over who to exclude that no earlier count separates is drawn by lot,
   * and the draw is recorded.
   */
  public function testExclusionTieIsDrawnAndRecorded() {
    $ballots = array_merge(
      $this->ballots(1, [self::A]),
      $this->ballots(1, [self::B]),
      $this->ballots(2, [self::C])
    );
    $result = $this->runCount(1, [self::A, self::B, self::C], $ballots);

    $this->assertEquals([self::C], $result['elected']);
    $this->assertSame([], $result['tied']);
    $draws = $this->draws($result);
    $this->assertCount(1, $draws);
    $this->assertSame('exclude', $draws[0]['purpose']);
    $this->assertEquals([self::A, self::B], $draws[0]['between']);
    $this->assertEquals($result['excluded'], [$draws[0]['chosen']]);
  }

  /**
   * A tie for the last seat is left tied: no draw chooses who is elected.
   */
  public function testTieForTheLastSeatIsNotBroken() {
    $ballots = array_merge(
      $this->ballots(5, [self::A]),
      $this->ballots(2, [self::B]),
      $this->ballots(2, [self::C])
    );
    $result = $this->runCount(2, [self::A, self::B, self::C], $ballots);

    $this->assertEquals([self::A], $result['elected']);
    $this->assertEquals([self::B, self::C], $result['tied']);
    $this->assertSame([], $result['excluded']);
    $this->assertSame([], $this->draws($result));
  }

  /**
   * The record holds each step with the votes after it.
   */
  public function testEveryCountIsRecorded() {
    $ballots = array_merge(
      $this->ballots(6, [self::A, self::B]),
      $this->ballots(2, [self::C]),
      $this->ballots(1, [self::D, self::C])
    );
    $result = $this->runCount(2, [self::A, self::B, self::C, self::D], $ballots);

    $this->assertEquals(9, $result['ballots']);
    // D is excluded, which leaves B and C for one seat, so the higher is elected.
    $this->assertEquals(['first', 'surplus', 'exclude', 'final'], array_column($result['counts'], 'type'));
    $this->assertEquals([self::C], $result['counts'][3]['elected']);
    [$first, $surplus] = $result['counts'];
    $this->assertEquals([self::A], $first['elected']);
    $this->assertEquals([self::A => 6, self::C => 2, self::D => 1], $first['received']);
    $this->assertEquals([2, 6], [$surplus['surplus'], $surplus['of']]);
    $this->assertEquals([self::B => 6], $surplus['received']);
    $this->assertEquals([self::A => 4, self::B => 2, self::C => 2, self::D => 1], $surplus['votes']);
  }

  /**
   * A ballot passed on a second time keeps its weight. B's surplus is 50 of
   * 150 votes: B's own 50 ballots are then worth 1/3 (16 votes for C) and the
   * 200 from A are worth 1/6 (33 votes for D), so C takes the last seat.
   * Sharing the surplus equally between the 250 ballots would elect D.
   */
  public function testSurplusKeepsTheWeightOfEachBallot() {
    $ballots = array_merge(
      $this->ballots(200, [self::A, self::B, self::D]),
      $this->ballots(50, [self::B, self::C]),
      $this->ballots(86, [self::C]),
      $this->ballots(62, [self::D])
    );
    $result = $this->runCount(3, [self::A, self::B, self::C, self::D], $ballots);

    $this->assertEquals(100, $result['quota']);
    $this->assertEquals([self::A, self::B, self::C], $result['elected']);
    $this->assertEquals([self::D], $result['continuing']);
  }

  /**
   * A surplus from an earlier count moves before a larger one that arose later.
   * A and B are elected on the first count and C when A's surplus moves. B's
   * surplus then reaches D before C's reaches E, so D is ahead at the last
   * count where they differed and takes the last seat.
   */
  public function testEarlierSurplusMovesBeforeLargerLaterOne() {
    $ballots = array_merge(
      $this->ballots(11, [self::A, self::B, self::C]),
      $this->ballots(7, [self::B, self::D]),
      $this->ballots(3, [self::C, self::E]),
      $this->ballots(2, [self::A, self::C]),
      $this->ballots(2, [self::A])
    );
    $result = $this->runCount(4, [self::A, self::B, self::C, self::D, self::E], $ballots);

    $this->assertEquals(6, $result['quota']);
    $this->assertEquals([self::A, self::B, self::C, self::D], $result['elected']);
    $this->assertSame([], $result['tied']);
  }

  /**
   * Many seats mean many surpluses passed on one after another, which must not
   * outgrow the numbers used for the transfer values.
   */
  public function testLargeElectionWithManySeats() {
    mt_srand(1);
    $candidateIds = range(1, 20);
    $ballots = [];
    for ($voter = 0; $voter < 5000; $voter++) {
      $weights = [];
      foreach ($candidateIds as $id) {
        $weights[$id] = (mt_rand(1, 1000000) / 1000000) ** (1 + $id / 3);
      }
      arsort($weights);
      $preferences = array_slice(array_keys($weights), 0, mt_rand(1, 20));
      $ballots[] = array_combine(range(1, count($preferences)), $preferences);
    }
    mt_srand();
    $result = $this->runCount(9, $candidateIds, $ballots);

    $this->assertCount(9, array_unique($result['elected']));
  }

  private function draws($result) {
    return array_merge(...array_column($result['counts'], 'draws'));
  }

  private function runCount($seats, $candidateIds, $ballots) {
    $count = new CRM_Elections_Helper_StvCount($seats, $candidateIds, $ballots);
    return $count->run();
  }

  /**
   * Build $n identical ballots numbering $preferences from 1.
   */
  private function ballots($n, $preferences) {
    $ballot = array_combine(range(1, count($preferences)), $preferences);
    return array_fill(0, $n, $ballot);
  }

}
