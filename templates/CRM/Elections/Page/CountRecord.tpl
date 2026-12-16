{if $backToElectionUrl}<p class="election-back">{include file="CRM/Elections/Frame/BackToElection.tpl"}</p>{/if}
{include file="CRM/Elections/Page/ResultsHeader.tpl"}

<div class="crm-elections-helptext-block">
    <p>{ts}Each step of the count, for checking how a result was reached. Only totals are shown, not how any one person voted.{/ts}</p>
</div>

{foreach from=$positions item=position}
    <h2 id="position-{$position.id}">{$position.name|escape}</h2>
    <p>{include file="CRM/Elections/Page/PositionResultTypeMessage.tpl"}</p>
    {include file="CRM/Elections/Page/CountSteps.tpl" record=$position.count_steps}
{foreachelse}
    <p>{ts}There is no count record for this election. One is made for positions counted by single transferable vote (STV).{/ts}</p>
{/foreach}

{include file="CRM/Elections/Page/ResultsFooter.tpl"}
