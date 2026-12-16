<?php

use CRM_Elections_ExtensionUtil as E;

/**
 * Turns the stored record of an STV count into the words and figures of the
 * count record page.
 */
class CRM_Elections_Helper_StvRecord {

  /**
   * @param string|null $json
   *   The count_record of a position.
   * @param array $candidates
   *   Nominations of the position, keyed by ID, with the name of the nominee.
   *
   * @return array|null
   *   seats, quota, ballots and the steps, each with its sentences and, when
   *   votes moved, a row for every candidate.
   */
  public static function forDisplay($json, array $candidates) {
    $record = json_decode((string) $json, TRUE);
    if (empty($record['counts'])) {
      return NULL;
    }
    $names = [];
    foreach ($candidates as $id => $candidate) {
      $names[$id] = $candidate['member_nominee.display_name'];
    }
    $name = function ($id) use ($names) {
      return $names[$id] ?? E::ts('Candidate %1', [1 => $id]);
    };
    $list = function ($ids) use ($name) {
      return implode(', ', array_map($name, $ids));
    };

    $steps = [];
    $previous = [];
    $excluded = [];
    foreach ($record['counts'] as $count) {
      $notes = [];
      foreach ($count['draws'] as $draw) {
        $text = $draw['purpose'] === 'exclude'
          ? E::ts('No earlier count separated %1. %2 was drawn by lot to be excluded.', [1 => $list($draw['between']), 2 => $name($draw['chosen'])])
          : E::ts('No earlier count separated %1. %2 was drawn by lot to have spare votes moved first.', [1 => $list($draw['between']), 2 => $name($draw['chosen'])]);
        $notes[] = $text;
      }
      switch ($count['type']) {
        case 'first':
          $title = E::ts('First choices');
          break;

        case 'surplus':
          $title = E::ts('Spare votes of %1', [1 => $name($count['candidate'])]);
          $notes[] = E::ts('%1 had %2 votes, %3 more than the quota. Each of those ballots moves at its value multiplied by %3 and divided by %2.', [1 => $name($count['candidate']), 2 => $count['of'], 3 => $count['surplus']]);
          break;

        case 'exclude':
          $title = E::ts('%1 excluded', [1 => $name($count['candidate'])]);
          $excluded[$count['candidate']] = TRUE;
          $notes[] = E::ts('Ballots moved: %1, each worth %2 of a vote.', [1 => $count['papers'], 2 => self::fraction($count['value'])]);
          break;

        default:
          $title = E::ts('Remaining seats');
      }
      if ($count['elected']) {
        $notes[] = E::ts('Elected: %1.', [1 => $list($count['elected'])]);
      }
      if (!empty($count['tied'])) {
        $notes[] = E::ts('Tied for the remaining seats, with no earlier count to separate them: %1.', [1 => $list($count['tied'])]);
      }

      $rows = [];
      $lost = NULL;
      if (isset($count['votes'])) {
        foreach ($count['votes'] as $id => $votes) {
          $rows[] = [
            'name' => $name($id),
            'papers' => $count['received'][$id] ?? 0,
            'change' => $votes - ($previous[$id] ?? 0),
            'votes' => $votes,
            'excluded' => !empty($excluded[$id]),
          ];
        }
        $previous = $count['votes'];
        $lost = $record['ballots'] - array_sum($count['votes']);
      }
      $steps[] = ['title' => $title, 'notes' => $notes, 'rows' => $rows, 'lost' => $lost];
    }

    return ['seats' => $record['seats'], 'quota' => $record['quota'], 'ballots' => $record['ballots'], 'steps' => $steps];
  }

  /**
   * A transfer value as a person reads it: the fraction, or a decimal when the
   * fraction is too long to be useful.
   */
  private static function fraction($value) {
    [$numerator, $denominator] = explode('/', $value);
    if ($denominator === '1') {
      return $numerator;
    }
    return strlen($value) <= 15 ? $value : bcdiv($numerator, $denominator, 8);
  }

}
