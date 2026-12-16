{if $position.result_status == $resultStatuses.results_majority}
    <p>{ts}Winner by clear majority.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_no_majority}
    <p>{ts}The result was a tie, so the tied candidates are listed and none of them is chosen over the others.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_most_votes}
    <p>{ts}Elected by the most votes.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_no_nominations}
    <p>{ts}There are not enough candidates for this position to generate a result.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_more_seats}
    <p>{ts}Not all seats were filled for this position.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_stv}
    <p>{ts}Elected by single transferable vote (STV), a proportional count.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_stv_tie}
    <p>{ts}Counted by single transferable vote (STV). The last seats were tied, so the tied candidates are listed and none of them is chosen over the others.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_equal_seats}
    <p>{ts}The number of candidates equals the number of seats, so all of them are elected.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_passed}
    <p>{ts}The question passed.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_failed}
    <p>{ts}The question did not pass.{/ts}</p>
{/if}

{if $position.result_status == $resultStatuses.results_no_quorum}
    <p>{ts}Not enough people took part (no quorum), so the question was not decided.{/ts}</p>
{/if}
