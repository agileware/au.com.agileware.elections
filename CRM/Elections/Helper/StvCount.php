<?php

/**
 * Single transferable vote (STV) count: Droop quota, Weighted Inclusive Gregory
 * surplus transfers and exclusion of one candidate at a time.
 *
 * A surplus is passed on by every ballot the elected candidate holds, each at
 * the value it arrived with multiplied by surplus / votes. Transfer values are
 * exact fractions, worked with bcmath because their numerators and
 * denominators outgrow PHP's integers after a few transfers. The votes
 * credited to a candidate by each transfer are rounded down to a whole number.
 *
 * Candidates with equal votes are separated by the most recent count at which
 * they differed. Where none does, the last seat is left tied, and any other
 * choice (who to exclude, which equal surplus moves first) is drawn by lot.
 * Every count and draw is recorded, so the result can be checked by hand.
 */
class CRM_Elections_Helper_StvCount {

  private $seats;
  private $candidateIds;
  private $ballots = [];

  private $quota;
  private $votes = [];
  private $status = [];
  private $parcels = [];
  private $history = [];
  private $elected = [];
  private $excluded = [];
  /**
   * Elected candidates whose surplus has not moved yet, grouped by the count that elected them, oldest first.
   */
  private $pendingSurpluses = [];
  private $counts = [];
  private $draws = [];
  private $action = [];
  private $tied = [];

  /**
   * @param int $seats
   * @param array $candidateIds
   * @param array $ballots
   *   One array per voter mapping preference rank to candidate ID. Preferences
   *   after the first break in the rank sequence are ignored.
   */
  public function __construct($seats, $candidateIds, $ballots) {
    $this->seats = (int) $seats;
    $this->candidateIds = array_values($candidateIds);

    foreach ($ballots as $ballot) {
      $ballot = $this->normaliseBallot($ballot);
      if (!empty($ballot)) {
        $this->ballots[] = $ballot;
      }
    }
  }

  /**
   * Run the count.
   *
   * @return array
   *   'elected' candidate IDs in order, 'tied' candidate IDs left level for the
   *   remaining seats, 'continuing' and 'excluded' candidate IDs, the 'quota',
   *   the number of 'ballots' counted and the 'counts': what happened at each
   *   step, with every candidate's votes after it.
   */
  public function run() {
    $this->quota = intdiv(count($this->ballots), $this->seats + 1) + 1;

    foreach ($this->candidateIds as $candidateId) {
      $this->votes[$candidateId] = 0;
      $this->status[$candidateId] = 'continuing';
      $this->parcels[$candidateId] = [];
    }

    $this->distributeFirstPreferences();

    while (count($this->elected) < $this->seats) {
      $continuing = $this->getContinuing();
      $vacancies = $this->seats - count($this->elected);

      if (count($continuing) <= $vacancies) {
        $this->electRemaining($this->orderByVotes($continuing));
        break;
      }

      if (!empty($this->pendingSurpluses)) {
        $this->distributeSurplus($this->takeNextSurplus());
        continue;
      }

      // One candidate too many: whoever is lowest decides the last seat.
      if (count($continuing) == $vacancies + 1) {
        $lowest = $this->countBack($this->withFewestVotes($continuing), TRUE);
        if (count($lowest) > 1) {
          // Nothing separates them, and a draw does not choose who is elected.
          $this->tied = $lowest;
          $this->electRemaining($this->orderByVotes(array_values(array_diff($continuing, $lowest))));
          break;
        }
        if ($vacancies == 1) {
          $this->electRemaining(array_values(array_diff($continuing, $lowest)));
          break;
        }
      }

      $this->exclude($this->choose($this->withFewestVotes($continuing), TRUE, 'exclude'));
    }

    return [
      'elected' => $this->elected,
      'tied' => $this->tied,
      'continuing' => $this->orderByVotes(array_values(array_diff($this->getContinuing(), $this->tied))),
      'excluded' => $this->excluded,
      'quota' => $this->quota,
      'ballots' => count($this->ballots),
      'counts' => $this->counts,
    ];
  }

  /**
   * Fill seats with candidates who are elected without reaching the quota.
   */
  private function electRemaining($candidateIds) {
    foreach ($candidateIds as $candidateId) {
      $this->elect($candidateId);
    }
    if ($candidateIds || $this->tied) {
      $this->counts[] = ['type' => 'final', 'elected' => $candidateIds, 'tied' => $this->tied, 'draws' => $this->draws];
      $this->draws = [];
    }
  }

  private function normaliseBallot($ballot) {
    ksort($ballot);
    $preferences = [];
    $expectedRank = 1;
    foreach ($ballot as $rank => $candidateId) {
      if ($rank != $expectedRank || !in_array($candidateId, $this->candidateIds)) {
        break;
      }
      $preferences[] = $candidateId;
      $expectedRank++;
    }
    return $preferences;
  }

  private function distributeFirstPreferences() {
    $firstPreferences = [];
    foreach ($this->ballots as $index => $ballot) {
      $firstPreferences[$ballot[0]][] = $index;
    }
    foreach ($firstPreferences as $candidateId => $ballotIndexes) {
      $this->parcels[$candidateId][] = [
        'ballots' => $ballotIndexes,
        'value' => [1, 1],
      ];
      $this->votes[$candidateId] = count($ballotIndexes);
    }
    $this->action = ['type' => 'first', 'received' => array_map('count', $firstPreferences)];
    $this->endCount();
  }

  /**
   * Transfer every ballot held by an elected candidate at a reduced value so
   * that the candidate keeps exactly a quota.
   */
  private function distributeSurplus($candidateId) {
    $surplus = $this->votes[$candidateId] - $this->quota;
    $total = $this->votes[$candidateId];
    $parcels = $this->parcels[$candidateId];
    $this->parcels[$candidateId] = [];
    $this->votes[$candidateId] = $this->quota;

    // A candidate elected on exactly a quota has nothing to pass on.
    if ($surplus > 0) {
      $reduced = [];
      foreach ($parcels as $parcel) {
        $reduced[] = [
          'ballots' => $parcel['ballots'],
          'value' => $this->multiply($parcel['value'], [$surplus, $total]),
        ];
      }
      $this->action = ['type' => 'surplus', 'candidate' => $candidateId, 'surplus' => $surplus, 'of' => $total];
      $this->action['received'] = $this->transfer($reduced);
      $this->endCount();
    }
  }

  /**
   * Exclude a candidate, transferring their ballots one transfer value at a
   * time, highest first. Each transfer is a separate count.
   */
  private function exclude($candidateId) {
    $this->status[$candidateId] = 'excluded';
    $this->excluded[] = $candidateId;

    $groups = [];
    foreach ($this->parcels[$candidateId] as $parcel) {
      $key = implode('/', $parcel['value']);
      if (!isset($groups[$key])) {
        $groups[$key] = ['ballots' => [], 'value' => $parcel['value']];
      }
      $groups[$key]['ballots'] = array_merge($groups[$key]['ballots'], $parcel['ballots']);
    }
    usort($groups, function ($groupA, $groupB) {
      return $this->compare($groupB['value'], $groupA['value']);
    });
    $this->parcels[$candidateId] = [];

    // A candidate with no ballots is still a step in the record.
    if (empty($groups)) {
      $groups = [['ballots' => [], 'value' => [1, 1]]];
    }
    $remaining = count($groups);
    foreach ($groups as $group) {
      $this->votes[$candidateId] -= $this->floor($this->multiply([count($group['ballots']), 1], $group['value']));
      $this->action = [
        'type' => 'exclude',
        'candidate' => $candidateId,
        'value' => implode('/', $group['value']),
        'papers' => count($group['ballots']),
      ];
      $this->action['received'] = $this->transfer([$group]);
      // Any fraction left behind goes with the last of the ballots.
      if (--$remaining == 0) {
        $this->votes[$candidateId] = 0;
      }
      $this->endCount();
      if (count($this->elected) >= $this->seats) {
        break;
      }
    }
    $this->votes[$candidateId] = 0;
  }

  /**
   * Pass ballots to their next continuing preference, crediting each
   * receiving candidate with the truncated value of the ballots received.
   *
   * @return int[]
   *   Number of ballots received, keyed by candidate ID.
   */
  private function transfer($parcels) {
    $received = [];
    $papers = [];
    foreach ($parcels as $parcel) {
      $byCandidate = [];
      foreach ($parcel['ballots'] as $ballotIndex) {
        $nextCandidateId = $this->getNextContinuing($this->ballots[$ballotIndex]);
        if ($nextCandidateId !== NULL) {
          $byCandidate[$nextCandidateId][] = $ballotIndex;
        }
      }
      foreach ($byCandidate as $candidateId => $ballotIndexes) {
        $this->parcels[$candidateId][] = [
          'ballots' => $ballotIndexes,
          'value' => $parcel['value'],
        ];
        $papers[$candidateId] = ($papers[$candidateId] ?? 0) + count($ballotIndexes);
        $value = $this->multiply([count($ballotIndexes), 1], $parcel['value']);
        $received[$candidateId] = isset($received[$candidateId]) ? $this->add($received[$candidateId], $value) : $value;
      }
    }

    foreach ($received as $candidateId => $value) {
      $this->votes[$candidateId] += $this->floor($value);
    }
    return $papers;
  }

  private function getNextContinuing($ballot) {
    foreach ($ballot as $candidateId) {
      if ($this->status[$candidateId] == 'continuing') {
        return $candidateId;
      }
    }
    return NULL;
  }

  /**
   * Record the tally and elect anyone who reached a quota.
   */
  private function endCount() {
    $this->history[] = $this->votes;

    $reachedQuota = array_filter($this->getContinuing(), function ($candidateId) {
      return $this->votes[$candidateId] >= $this->quota;
    });
    $electedNow = [];
    foreach ($this->orderByVotes(array_values($reachedQuota)) as $candidateId) {
      if (count($this->elected) < $this->seats) {
        $this->elect($candidateId);
        $electedNow[] = $candidateId;
      }
    }
    if ($electedNow) {
      $this->pendingSurpluses[] = $electedNow;
    }
    $this->counts[] = $this->action + ['votes' => $this->votes, 'elected' => $electedNow, 'draws' => $this->draws];
    $this->draws = [];
  }

  private function elect($candidateId) {
    $this->status[$candidateId] = 'elected';
    $this->elected[] = $candidateId;
  }

  /**
   * Surpluses move in the order they arose. Among those from the same count the
   * largest goes first.
   */
  private function takeNextSurplus() {
    $candidateId = $this->choose($this->withMostVotes($this->pendingSurpluses[0]), FALSE, 'surplus');
    $this->pendingSurpluses[0] = array_values(array_diff($this->pendingSurpluses[0], [$candidateId]));
    if (empty($this->pendingSurpluses[0])) {
      array_shift($this->pendingSurpluses);
    }
    return $candidateId;
  }

  private function getContinuing() {
    return array_values(array_filter($this->candidateIds, function ($candidateId) {
      return $this->status[$candidateId] == 'continuing';
    }));
  }

  private function withMostVotes($candidateIds) {
    $most = max(array_intersect_key($this->votes, array_flip($candidateIds)));
    return array_values(array_filter($candidateIds, function ($candidateId) use ($most) {
      return $this->votes[$candidateId] == $most;
    }));
  }

  private function withFewestVotes($candidateIds) {
    $fewest = min(array_intersect_key($this->votes, array_flip($candidateIds)));
    return array_values(array_filter($candidateIds, function ($candidateId) use ($fewest) {
      return $this->votes[$candidateId] == $fewest;
    }));
  }

  /**
   * Order candidates by votes. Those that nothing separates keep the order they
   * were given in: the order decides nothing, so no lot is drawn.
   */
  private function orderByVotes($candidateIds) {
    $ordered = [];
    while (!empty($candidateIds)) {
      $candidateId = $this->countBack($this->withMostVotes($candidateIds), FALSE)[0];
      $ordered[] = $candidateId;
      $candidateIds = array_values(array_diff($candidateIds, [$candidateId]));
    }
    return $ordered;
  }

  /**
   * Narrow down candidates with equal votes using the most recent count at
   * which their votes differed.
   *
   * @param array $candidateIds
   * @param bool $fewest
   *   TRUE to keep those with the fewest votes, FALSE for the most.
   *
   * @return array
   *   One candidate ID, or several that no count separates.
   */
  private function countBack($candidateIds, $fewest) {
    for ($count = count($this->history) - 1; $count >= 0 && count($candidateIds) > 1; $count--) {
      $votes = array_intersect_key($this->history[$count], array_flip($candidateIds));
      $target = $fewest ? min($votes) : max($votes);
      $candidateIds = array_keys($votes, $target);
    }
    return array_values($candidateIds);
  }

  /**
   * Choose one of several candidates, drawing lots if no count separates them.
   *
   * @param array $candidateIds
   * @param bool $fewest
   * @param string $purpose
   *   'exclude' or 'surplus', recorded with a draw.
   */
  private function choose($candidateIds, $fewest, $purpose) {
    $candidateIds = $this->countBack($candidateIds, $fewest);
    if (count($candidateIds) == 1) {
      return $candidateIds[0];
    }
    $chosen = $candidateIds[random_int(0, count($candidateIds) - 1)];
    $this->draws[] = ['purpose' => $purpose, 'between' => $candidateIds, 'chosen' => $chosen];
    return $chosen;
  }

  private function multiply($a, $b) {
    return $this->reduce([bcmul($a[0], $b[0]), bcmul($a[1], $b[1])]);
  }

  private function add($a, $b) {
    return $this->reduce([bcadd(bcmul($a[0], $b[1]), bcmul($b[0], $a[1])), bcmul($a[1], $b[1])]);
  }

  private function compare($a, $b) {
    return bccomp(bcmul($a[0], $b[1]), bcmul($b[0], $a[1]));
  }

  private function floor($a) {
    return (int) bcdiv($a[0], $a[1]);
  }

  private function reduce($a) {
    $x = (string) $a[0];
    $y = (string) $a[1];
    while (bccomp($y, '0') != 0) {
      [$x, $y] = [$y, bcmod($x, $y)];
    }
    return bccomp($x, '0') == 0 ? ['0', '1'] : [bcdiv($a[0], $x), bcdiv($a[1], $x)];
  }

}
