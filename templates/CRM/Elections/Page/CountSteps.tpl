<div class="election-count-record">
    <p>{ts 1=$record.ballots 2=$record.seats 3=$record.quota}Ballots counted: %1. Seats: %2. Votes needed to win a seat (the quota): %3.{/ts}</p>
    {foreach from=$record.steps item=step name=steps}
        <h3>{ts 1=$smarty.foreach.steps.iteration}Step %1:{/ts} {$step.title|escape}</h3>
        {foreach from=$step.notes item=note}
            <p>{$note|escape}</p>
        {/foreach}
        {if $step.rows}
            <table class="election-count-table">
                <thead>
                    <tr>
                        <th scope="col">{ts}Candidate{/ts}</th>
                        <th scope="col">{ts}Ballots received{/ts}</th>
                        <th scope="col">{ts}Change in votes{/ts}</th>
                        <th scope="col">{ts}Votes{/ts}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$step.rows item=row}
                        <tr>
                            <th scope="row">{$row.name|escape}{if $row.excluded} {ts}(excluded){/ts}{/if}</th>
                            <td>{$row.papers}</td>
                            <td>{$row.change}</td>
                            <td>{$row.votes}</td>
                        </tr>
                    {/foreach}
                    <tr>
                        <th scope="row">{ts}Not passed on{/ts}</th>
                        <td></td>
                        <td></td>
                        <td>{$step.lost}</td>
                    </tr>
                </tbody>
            </table>
        {/if}
    {/foreach}
    <p>{ts}Votes are not passed on when a ballot has no further choice, or when parts of a vote are rounded down.{/ts}</p>
</div>
