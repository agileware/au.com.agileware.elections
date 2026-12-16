<div class="crm-elections-helptext-block">
  <p>{ts}A position is a role people stand for. One or more people can be elected to it. Fields marked * are required.{/ts}</p>
</div>

<div class="crm-block crm-form-block crm-create-election-position-form-block crm-election-form-block-container">
  <table class="form-layout">
    <tr class="crm-create-election-position-form-block-name">
      <td class="label">{$form.name.label}</td>
      <td>{$form.name.html}
				<p class="description">{ts}The name of the position, shown on the nomination form and the ballot.{/ts}</p></td>
		</tr>
    <tr class="crm-create-election-position-form-block-name">
      <td class="label">{$form.position_type.label}</td>
      <td>{$form.position_type.html}
				<p class="description">{ts}A position is something people stand for. A question is a yes or no question voters answer.{/ts}</p></td>
		</tr>
    <tr class="crm-create-election-position-form-block-name election-position-only">
      <td class="label">{$form.quantity.label}</td>
      <td>{$form.quantity.html}
				<p class="description">{ts}The number of people to be elected to this position.{/ts}</p></td>
		</tr>
    {if !empty($form.counting_method)}
    <tr class="crm-create-election-position-form-block-counting-method election-position-only">
      <td class="label">{$form.counting_method.label}</td>
      <td>{$form.counting_method.html}
        <p class="description"><strong>{ts}Instant-runoff (IRV){/ts}</strong>: {ts}The candidate with the fewest votes drops out, and those ballots move to the next choice, until one candidate has more than half. Best for one seat, because any other seats go to the next highest and the result is not proportional.{/ts}</p>
        <p class="description"><strong>{ts}Single transferable vote (STV){/ts}</strong>: {ts}A candidate is elected on reaching a set share of the votes, and votes they did not need move to voters' next choices. Best for several seats, so that different groups of voters are each represented.{/ts}</p>
        <details class="description">
          <summary>{ts}How the STV count works{/ts}</summary>
          <ol style="list-style: decimal; padding-left: 2em;">
            <li>{ts}The quota, the votes needed to win a seat, is the number of ballots divided by one more than the number of seats, rounded down, plus 1. With 100 ballots and 3 seats it is 26.{/ts}</li>
            <li>{ts}Every ballot counts for its first choice. Anyone who reaches the quota is elected.{/ts}</li>
            <li>{ts}Votes above the quota move on. All of that candidate's ballots go to their next choice at a reduced value: the value each had, multiplied by the spare votes and divided by the candidate's votes.{/ts} {ts}Spare votes move in the order candidates were elected, the largest first when several were elected at once.{/ts}</li>
            <li>{ts}When there are no spare votes to move, the candidate with the fewest drops out and their ballots move to the next choice at the value they had.{/ts}</li>
            <li>{ts}This repeats until every seat is filled, or only as many candidates remain as there are seats left.{/ts}</li>
          </ol>
          <p>{ts}Parts of a vote are rounded down. Ties are settled by earlier rounds. If none separates them, a tie for the last seat is shown as tied, and any other tie is drawn by lot. The results show every step.{/ts}</p>
        </details></td>
		</tr>
    {/if}
    <tr class="crm-create-election-position-form-block-name">
      <td class="label">{$form.sortorder.label}</td>
      <td>{$form.sortorder.html}
				<p class="description">{ts}The place of this position on the ballot.{/ts}</p></td>
		</tr>
    <tr class="election-question-only">
      <td class="label">{$form.yes_label.label}</td>
      <td>{$form.yes_label.html}<p class="description">{ts}Shown on the ballot instead of Yes, for example For or Approve.{/ts}</p></td>
    </tr>
    <tr class="election-question-only">
      <td class="label">{$form.no_label.label}</td>
      <td>{$form.no_label.html}<p class="description">{ts}Shown instead of No, for example Against or Reject.{/ts}</p></td>
    </tr>
    <tr class="election-question-only">
      <td class="label">{$form.abstain_label.label}</td>
      <td>{$form.abstain_label.html}<p class="description">{ts}Leave empty for no Abstain choice. An abstention counts towards the quorum and not towards the percentage.{/ts}</p></td>
    </tr>
    <tr class="election-question-only">
      <td class="label">{$form.pass_threshold_choice.label}</td>
      <td>{$form.pass_threshold_choice.html} <span class="election-threshold-custom">{$form.pass_threshold_custom.html} %</span>
        <p class="description">{ts}The share of Yes out of Yes plus No needed to pass, so a tie fails and abstentions are not counted.{/ts}</p></td>
    </tr>
    <tr class="election-question-only">
      <td class="label">{$form.quorum_percent.label}</td>
      <td>{$form.quorum_percent.html} %
        <p class="description">{ts}The share of the people allowed to vote who must take part, including abstentions. If fewer take part the result is &quot;no quorum, not decided&quot;; leave it empty for no quorum.{/ts}</p></td>
    </tr>
    <tr class="election-question-only">
      <td class="label">{$form.resolution_text.label}</td>
      <td>{$form.resolution_text.html}<p class="description">{ts}The full wording of the resolution, shown above the question.{/ts}</p></td>
    </tr>
    <tr class="crm-create-election-position-form-block-name election-position-only">
      <td class="label">{$form.write_ins_per_seat.label}</td>
      <td>{$form.write_ins_per_seat.html}
				<p class="description">{ts}How many people a voter can write in for each seat, from 0 to 10. 0 means write-ins are off.{/ts}</p></td>
		</tr>
		<tr class="crm-create-election-position-form-block-description">
      <td class="label">{$form.description.label}</td>
      <td>{$form.description.html}
				<p class="description">{ts}More about the position, shown on the nomination form and the ballot.{/ts}</p></td>
		</tr>

    <tr class="crm-create-election-position-form-block-buttons">
      <td colspan="2">
        <div class="crm-submit-buttons">
          {include file="CRM/common/formButtons.tpl" location="bottom"}
    {if !$isPopup}{include file="CRM/Elections/Frame/BackButtons.tpl"}{/if}
        </div>
      </td>
    </tr>
  </table>
</div>

{literal}
<script type="text/javascript">
  CRM.$(function ($) {
    function sync() {
      var question = $('#position_type').val() === 'referendum';
      $('.election-question-only').toggle(question);
      $('.election-position-only').toggle(!question);
      $('.election-threshold-custom').toggle($('#pass_threshold_choice').val() === 'custom');
    }
    $('#position_type, #pass_threshold_choice').on('change', sync);
    sync();
  });
</script>
{/literal}
