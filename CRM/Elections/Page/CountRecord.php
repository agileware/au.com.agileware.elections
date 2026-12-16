<?php
use CRM_Elections_ExtensionUtil as E;

/**
 * Each step of the STV counts of an election. It is open to the same people, at
 * the same time, as the election summary.
 */
class CRM_Elections_Page_CountRecord extends CRM_Elections_Page_ElectionSummary {

  protected function titleFor($electionName) {
    return E::ts('Count Record for %1', [1 => $electionName]);
  }

  protected function shortTitle() {
    return E::ts('Count Record');
  }

  protected function positions($electionId) {
    return array_filter(CRM_Elections_BAO_ElectionResult::getResultsAndSummary($electionId), function ($position) {
      return !empty($position['count_steps']);
    });
  }

}
