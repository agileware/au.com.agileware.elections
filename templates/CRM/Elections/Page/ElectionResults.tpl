<div class="crm-election-view-block">
    {include file="CRM/Elections/Page/ResultsHeader.tpl"}
    {include file="CRM/Elections/Page/WelcomeMessage.tpl"}

    <p>{$election->description|escape|nl2br}</p>

    {include file="CRM/Elections/Page/ElectionHelpText.tpl"}

    {if empty($positions)}
        <div class="messages status no-popup">
            {ts}There were no positions added in this election.{/ts}
        </div>
    {/if}

    <h2>{ts}Election Results{/ts}</h2>
    <p class="election-results-links"><a href="{crmURL p="civicrm/elections/summary" q="`$checksum_query['query']`"}" class="election-btn election-btn-quiet">{ts}View Election Summary{/ts}</a></p>

    {foreach from = $positions key = k item = position}
      {if $position.position_type|default:'election' == 'referendum'}
        <div class="crm-election-position-result-block election-result-position election-result-question">
            <h3>{$position.name|escape}</h3>
            {if $position.resolution_text|default:''}<p class="election-question-resolution">{$position.resolution_text|default:''|escape|nl2br}</p>{/if}
            <p class="election-question-outcome election-outcome-{$position.result_status|escape}">
                {if $position.result_status == $resultStatuses.results_passed}<span class="election-winner-badge">{ts}Passed{/ts}</span>
                {elseif $position.result_status == $resultStatuses.results_no_quorum}<span class="election-winner-badge election-winner-badge-tie">{ts}No quorum{/ts}</span>
                {else}<span class="election-winner-badge election-winner-badge-fail">{ts}Not passed{/ts}</span>{/if}
                {include file="CRM/Elections/Page/PositionResultTypeMessage.tpl"}
            </p>
        </div>
      {else}
        <div class="crm-election-position-result-block election-result-position">
            <h3>{ts 1=$position.name|escape count=$position.quantity plural="Winners for %1"}Winner for %1{/ts}</h3>
            <span class="winner-type-label">
                {include file="CRM/Elections/Page/PositionResultTypeMessage.tpl"}
             </span>
        </div>

        {if $position.result_status != $resultStatuses.results_no_nominations}
                {assign var="memberdisplayname" value="member_nominee.display_name"}
                {assign var='memberdisplayimage' value='member_nominee.image_URL'}
                <div class="election_row_style">
                {assign var="filled" value=0}
                {foreach from = $position.ranks key = k item = rank}
                    {if $filled < $position.quantity}
                        {assign var="groupTied" value=($filled + $rank|@count > $position.quantity)}
                        {foreach from = $rank item = member}
                            <div class="election-positions-rank-block">
                                <a href="{crmURL p="civicrm/elections/candidate" q="`$checksum_query['query']`&enid=`$position.candidates.$member.id`"}">
                                    <div class="crm-election-nominated-block">
                                        {assign var='profilePicUrl' value=$position.candidates.$member.$memberdisplayimage}
                                        {if $election->showPhotos}<img src="{$profilePicUrl|escape}" alt="" />{/if}
                                        {$position.candidates.$member.$memberdisplayname|escape}
                                        {if $groupTied}<span class="election-winner-badge election-winner-badge-tie">{ts}Tied{/ts}</span>{else}<span class="election-winner-badge">{ts}Winner{/ts}</span>{/if}
                                    </div>
                                </a>
                            </div><!-- ending of election-positions-rank-block -->
                        {/foreach}
                        {assign var="filled" value=$filled+$rank|@count}
                    {/if}
                {/foreach}
                </div>
                {foreach from = $position.candidates item = excludedCandidate}
                    {if $excludedCandidate.elected_elsewhere|default:''}
                        <div class="election-positions-rank-block election-positions-excluded-elsewhere">
                            <div class="crm-election-nominated-block">
                                {if $election->showPhotos}<img src="{$excludedCandidate.$memberdisplayimage|escape}" alt="" />{/if}
                                {$excludedCandidate.$memberdisplayname|escape}
                                <span class="election-winner-badge election-winner-badge-excluded">{ts 1=$excludedCandidate.elected_elsewhere|escape}Already elected as %1{/ts}</span>
                            </div>
                        </div><!-- ending of election-positions-rank-block -->
                    {/if}
                {/foreach}
        {/if}
      {/if}
    {/foreach}
    {include file="CRM/Elections/Page/ResultsFooter.tpl"}
</div>
