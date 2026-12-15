import { test, expect } from '@playwright/test';
import { advanceCouncil, councilNominationIds, moveToStage, reseedCouncil } from '../../fixtures/civi';
import { council } from '../../fixtures/personas';
import { personaUrl } from '../../fixtures/personas';
import { AUTH_DIR } from '../../fixtures/global-setup';
import { frontUrl } from '../../fixtures/cms';
import fs from 'node:fs';
import path from 'node:path';

/**
 * The election page tells each person where the election is (a stage stepper) and what they can do now
 * (one sentence and a button), at every stage, for the people who matter at that stage.
 */
test.describe.configure({ mode: 'serial', retries: 0 });

async function view(browser: import('@playwright/test').Browser, persona: string) {
  const context = await browser.newContext();
  const page = await context.newPage();
  await page.goto(personaUrl(persona, 'civicrm/elections/view'));
  await page.waitForLoadState('networkidle');
  return { page, close: () => context.close() };
}

async function stepper(page: import('@playwright/test').Page) {
  const items = page.locator('.election-stepper .election-step');
  await expect(items).toHaveCount(4);
  const labels = await items.locator('.election-step-label').evaluateAll((els) => els.map((e) => (e.firstChild?.textContent || '').trim()));
  expect(labels).toEqual(['Nominations open', 'Candidates advertised', 'Voting open', 'Results published']);
  return {
    states: await items.evaluateAll((els) => els.map((e) => e.className.replace(/.*election-step-(passed|current|upcoming).*/, '$1'))),
    current: await page.locator('.election-stepper [aria-current="step"] .election-step-label').evaluateAll((els) => els.map((e) => (e.firstChild?.textContent || '').trim())),
  };
}

test('nominations: a voter is invited to nominate, an outsider is told they cannot', async ({ browser }) => {
  reseedCouncil();
  const voter = await view(browser, 'V01');
  expect((await stepper(voter.page)).current).toEqual(['Nominations open']);
  expect((await stepper(voter.page)).states).toEqual(['current', 'upcoming', 'upcoming', 'upcoming']);
  const panel = voter.page.locator('.election-next-action');
  await expect(panel).toContainText('Nominations close on');
  await expect(panel.getByRole('link', { name: 'Nominate', exact: true })).toBeVisible();
  // The times are said once, with the zone's name, and there is no link to another site.
  await expect(voter.page.locator('.election-timezone-note')).toHaveCount(1);
  await expect(voter.page.locator('.election-timezone-note')).toContainText(/^Times are shown in \S+\.$/);
  await expect(voter.page.locator('.election-timezone-note a')).toHaveCount(0);
  await expect(voter.page.getByText(/You are taking part as Voter 01/)).toBeVisible();
  // No administrator tools on the front end, and the welcome line is not a heading (it would break the heading order).
  await expect(voter.page.getByRole('link', { name: /Edit Election|Delete Election|Create Election/ })).toHaveCount(0);
  await expect(voter.page.locator('.welcome-message h1, .welcome-message h2')).toHaveCount(0);
  expect(await voter.page.locator('.crm-container h1').count()).toBeLessThanOrEqual(1);
  await voter.close();

  const outsider = await view(browser, 'OUT');
  const note = outsider.page.locator('.election-next-action');
  await expect(note).toContainText('not able to nominate');
  await expect(note.getByRole('link')).toHaveCount(0);
  await outsider.close();
});

test('the list of elections shows a card with the stage and the button for it', async ({ browser }) => {
  // The list is for logged-in members (the saved member session), so it is skipped where there is none.
  const state = path.join(AUTH_DIR, 'member.json');
  test.skip(!fs.existsSync(state), 'No saved member session on this CMS');
  const context = await browser.newContext({ storageState: state });
  const list = await context.newPage();
  await list.goto(frontUrl('civicrm/elections'));
  await list.waitForLoadState('networkidle');
  const card = list.locator('.election-card', { hasText: 'Playwright Council Election' });
  await expect(card.locator('.election-badge')).toHaveText('Nominations open');
  // One button, the next step in the words of the standards, and no administrator links or time zone link.
  await expect(card.locator('a.election-btn')).toHaveCount(1);
  await expect(card.locator('a.election-btn')).toHaveText(/^(Nominate|Accept Nomination|View Election)/);
  await expect(card.getByRole('link', { name: /Positions|Edit|Delete|Activate/ })).toHaveCount(0);
  await expect(list.getByRole('link', { name: /Create Election|Add Election/ })).toHaveCount(0);
  await expect(list.locator('.election-timezone-note')).toHaveCount(1);
  await expect(list.locator('.election-card-timezone, .election-timezone-note a')).toHaveCount(0);
  await context.close();
});

test('the list of elections opens on a personal link and keeps the link on its buttons', async ({ browser }) => {
  // A person with no login who follows their personal link to the list must not be refused, and the button on
  // a card must lead to the election without asking them to log in.
  const voter = await view(browser, 'V01');
  await voter.close();
  const context = await browser.newContext();
  const list = await context.newPage();
  await list.goto(personaUrl('V01', 'civicrm/elections'));
  await list.waitForLoadState('networkidle');
  await expect(list.locator('body')).not.toContainText('do not have permission');
  const card = list.locator('.election-card', { hasText: 'Playwright Council Election' });
  await expect(card.locator('.election-badge')).toHaveText('Nominations open');
  const button = card.locator('a.election-btn').first();
  await expect(button).toContainText('Nominate');
  await expect(button).toHaveAttribute('href', /cid=\d+/);
  await expect(button).toHaveAttribute('href', /cs=/);
  await button.click();
  await list.waitForLoadState('networkidle');
  await expect(list.locator('.election-stepper')).toBeVisible();
  await expect(list.locator('body')).not.toContainText('not authorised');
  await context.close();
});

test('nominations: the person who nominated is told it is waiting for a second, someone else can second it', async ({ browser }) => {
  reseedCouncil();
  const ids = councilNominationIds(council().election_id);
  const nominationBlock = (page: import('@playwright/test').Page) => page.locator('.crm-election-nominated-block.inside', { hasText: 'Nominee 08' }).first().locator('xpath=..');

  // V01 made the only nomination of N08 for President, so there is nothing for them to second.
  const nominator = await view(browser, 'V01');
  const own = nominationBlock(nominator.page);
  await expect(own.locator('.election-chip-waiting').filter({ hasText: 'Waiting for a second' })).toHaveCount(1);
  await expect(own.getByRole('link', { name: 'Second Nomination' })).toHaveCount(0);
  await nominator.close();

  // Another voter is still offered the button for the same nomination.
  const other = await view(browser, 'V12');
  const theirs = nominationBlock(other.page);
  await expect(theirs.getByRole('link', { name: 'Second Nomination' })).toHaveAttribute('href', new RegExp(`enid=${ids['President|N08']}`));
  await expect(theirs.locator('.election-chip-waiting').filter({ hasText: 'Waiting for a second' })).toHaveCount(0);
  await other.close();
});

test('candidates: a nominee is asked to respond, everyone else sees the candidates', async ({ browser }) => {
  advanceCouncil('fill-nominations');
  moveToStage('advertise');
  const nominee = await view(browser, 'N01');
  const states = (await stepper(nominee.page)).states;
  expect(states).toEqual(['passed', 'current', 'upcoming', 'upcoming']);
  const panel = nominee.page.locator('.election-next-action');
  await expect(panel).toContainText('You have been nominated for');
  await expect(panel).toContainText('Accept or decline');
  const respond = panel.getByRole('link', { name: 'Accept Nomination' });
  await expect(respond).toHaveAttribute('href', /nominations\/accept/);
  // Their own nominations, with where each stands and what they can do.
  const mine = nominee.page.locator('.election-my-nominations');
  await expect(mine.locator('.election-my-nomination').first()).toContainText('Waiting for your answer');
  await expect(mine.getByRole('link', { name: 'Accept Nomination' }).first()).toBeVisible();
  await expect(mine.getByRole('link', { name: 'Decline' }).first()).toBeVisible();
  await nominee.close();

  // Someone who still needs another nominator is told so, and cannot accept yet.
  const unseconded = await view(browser, 'N08');
  await expect(unseconded.page.locator('.election-my-nominations')).toContainText('Waiting for 1 more nominator');
  await expect(unseconded.page.locator('.election-my-nominations').getByRole('link', { name: 'Accept Nomination' })).toHaveCount(0);
  await unseconded.close();

  const voter = await view(browser, 'V05');
  await expect(voter.page.locator('.election-next-action')).toContainText('Nominations closed on');
  await expect(voter.page.locator('.election-next-action').getByRole('link')).toHaveCount(0);
  await voter.close();

  // The candidate page has one primary button at most, and a quiet link back to the election that keeps the
  // election and the personal link. The old "Back" button is gone.
  const ids = councilNominationIds(council().election_id);
  const candidate = await view(browser, 'V05');
  await candidate.page.goto(personaUrl('V05', 'civicrm/elections/candidate', { enid: ids['President|N01'] }));
  await candidate.page.waitForLoadState('networkidle');
  const back = candidate.page.getByRole('link', { name: 'Back to the election' });
  await expect(back).toHaveCount(1);
  await expect(back).toHaveClass(/election-btn-quiet/);
  await expect(back).toHaveAttribute('href', /eid=\d+/);
  await expect(back).toHaveAttribute('href', /cid=\d+/);
  await expect(candidate.page.getByRole('link', { name: 'Back', exact: true })).toHaveCount(0);
  await expect(candidate.page.locator('a.election-btn:not(.election-btn-quiet)')).toHaveCount(0);
  await expect(candidate.page.locator('.election-chip').first()).toContainText(/Accepted|Waiting|Withdrawn/);
  await back.click();
  await candidate.page.waitForLoadState('networkidle');
  await expect(candidate.page.locator('.election-stepper')).toBeVisible();
  await candidate.close();
});

test('voting: vote now, change your vote, or not allowed to vote', async ({ browser }) => {
  advanceCouncil('fill-responses');
  moveToStage('voting');
  advanceCouncil('fill-ballots');
  const newVoter = await view(browser, 'V29');
  expect((await stepper(newVoter.page)).states).toEqual(['passed', 'passed', 'current', 'upcoming']);
  await expect(newVoter.page.locator('.election-next-action')).toContainText('Voting closes on');
  await expect(newVoter.page.locator('.election-next-action').getByRole('link', { name: 'Vote', exact: true })).toBeVisible();
  await newVoter.close();

  const voted = await view(browser, 'V01');
  const panel = voted.page.locator('.election-next-action');
  await expect(panel).toContainText('You voted on');
  await expect(panel.getByRole('link', { name: 'Change Vote' })).toHaveAttribute('href', /elections\/vote/);
  // The person's own ballot is shown back to them: each position with their choices in order.
  const own = voted.page.locator('.election-your-vote');
  await expect(own).toContainText('President');
  await expect(own.locator('ol').first().locator('li').first()).toContainText('Nominee');
  await voted.close();

  const outsider = await view(browser, 'OUT');
  await expect(outsider.page.locator('.election-next-action')).toContainText("Only people in this election's groups can vote");
  await expect(outsider.page.locator('.election-next-action').getByRole('link')).toHaveCount(0);
  await outsider.close();
});

test('ballot: candidates are put in order by dragging, by the buttons or by the drop-downs, which stay the record', async ({ browser }) => {
  const { page, close } = await view(browser, 'V28');
  await page.goto(personaUrl('V28', 'civicrm/elections/vote'));
  await page.waitForLoadState('networkidle');
  const block = page.locator('.crm-vote-election-form-block.election-rank-enhanced').first();
  await expect(block.locator('.election-rank-hint')).toContainText('drag them, or use Move Up and Move Down');
  const rows = block.locator('.election-rank-list > .vote-candidate-row');
  const names = await rows.evaluateAll((els) => els.map((e) => (e.querySelector('label')?.textContent || '').trim()));
  expect(names.length).toBeGreaterThanOrEqual(2);
  const [a, b] = names;
  const row = (name: string) => rows.filter({ has: page.locator('label', { hasText: name }) });
  const rankOf = (name: string) => row(name).locator('input[name^="candidate_"]').inputValue();
  const ranks = async () => [await rankOf(a), await rankOf(b)];
  /** A ranking button's spoken name: its visible words, then ": " and the candidate (Chrome may put a space before the colon). */
  const named = (label: string, name: string) => new RegExp(`^${label}\\s*:\\s*${name}$`);
  const order = async () => (await rows.evaluateAll((els) => els.map((e) => (e.querySelector('label')?.textContent || '').trim()))).slice(0, 2);
  /** Drags a candidate by its handle to a point on the page. */
  const drag = async (name: string, to: { x: number; y: number }) => {
    const from = (await row(name).locator('.election-rank-handle').boundingBox())!;
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x, to.y, { steps: 10 });
    await page.mouse.up();
  };

  // Nothing is ranked yet: every row says so, under the "Not ranked yet" line.
  await expect(block.locator('.election-rank-divider')).toHaveText('Not ranked yet');
  await expect(row(a).locator('.election-rank-badge')).toHaveText('Not ranked');

  // The buttons: their spoken names start with the words shown and end with the candidate.
  await block.getByRole('button', { name: named('Add to Ranking', b) }).click();
  await expect(row(b).locator('.election-rank-badge')).toHaveText('Rank 1');
  await expect(block.locator('.election-rank-announce')).toHaveText(`${b} is now rank 1.`);
  await block.getByRole('button', { name: named('Add to Ranking', a) }).click();
  expect(await ranks()).toEqual(['2', '1']);
  expect(await order()).toEqual([b, a]);
  // The line stays when everyone is ranked, so a candidate can still be dropped below it.
  await expect(block.locator('.election-rank-list > :last-child')).toHaveClass(/election-rank-divider/);
  await block.getByRole('button', { name: named('Move Up', a) }).click();
  expect(await ranks()).toEqual(['1', '2']);
  expect(await order()).toEqual([a, b]);
  // The first has no Move Up and the last no Move Down.
  await expect(row(a).getByRole('button', { name: /^Move Up/ })).toHaveCount(0);
  await expect(row(b).getByRole('button', { name: /^Move Down/ })).toHaveCount(0);
  // Keyboard: focus stays on the row that moved, so it can be moved again.
  await row(a).getByRole('button', { name: /^Move Down/ }).focus();
  await page.keyboard.press('Enter');
  expect(await ranks()).toEqual(['2', '1']);
  await expect(row(a).getByRole('button', { name: /^Move Up/ })).toBeFocused();

  // Dragging: the second, dropped above the first, becomes rank 1.
  const top = (await rows.first().boundingBox())!;
  await drag(a, { x: top.x + 20, y: top.y + 5 });
  expect(await ranks()).toEqual(['1', '2']);
  expect(await order()).toEqual([a, b]);

  // Removing one: it goes below the "Not ranked yet" line. Dragged back above it, it is ranked again.
  await block.getByRole('button', { name: named('Remove from Ranking', a) }).click();
  expect(await ranks()).toEqual(['', '1']);
  await expect(block.locator('.election-rank-announce')).toHaveText(`${a} is no longer ranked.`);
  expect(await order()).toEqual([b, a]);
  const first = (await rows.first().boundingBox())!;
  await drag(a, { x: first.x + 20, y: first.y + 5 });
  expect(await ranks()).toEqual(['1', '2']);
  // Dragged below the last row, a candidate is no longer ranked.
  const line = (await block.locator('.election-rank-divider').boundingBox())!;
  // (The drop box, about 3rem, pushes the line down while dragging, so drop well below where it was.)
  await drag(a, { x: line.x + 20, y: line.y + line.height + 120 });
  expect(await ranks()).toEqual(['', '1']);

  // A rank chosen in a drop-down moves the row to its place.
  await page.evaluate((name) => {
    // @ts-ignore CRM is CiviCRM's global
    const $row = CRM.$('.crm-vote-election-form-block.election-rank-enhanced').first().find('.election-rank-list > .vote-candidate-row').filter((i: number, e: Element) => (e.querySelector('label')?.textContent || '').trim() === name);
    $row.find('input[name^="candidate_"]').val('1').trigger('change');
  }, a);
  await page.evaluate((name) => {
    // @ts-ignore CRM is CiviCRM's global
    const $row = CRM.$('.crm-vote-election-form-block.election-rank-enhanced').first().find('.election-rank-list > .vote-candidate-row').filter((i: number, e: Element) => (e.querySelector('label')?.textContent || '').trim() === name);
    $row.find('input[name^="candidate_"]').val('2').trigger('change');
  }, b);
  expect(await order()).toEqual([a, b]);
  await expect(page.locator('.election-rank-problem')).toHaveCount(0);
  await close();
});

test('ballot: ranks are checked as they are chosen and the vote is reviewed before it is saved', async ({ browser }) => {
  const data = council();
  const ids = councilNominationIds(data.election_id);
  const first = ids['President|N01'];
  const second = ids['President|N02'];
  const { page, close } = await view(browser, 'V29');
  await page.goto(personaUrl('V29', 'civicrm/elections/vote'));
  await page.waitForLoadState('networkidle');
  const setRank = (nomination: number, rank: string) => page.evaluate(([n, r]) => {
    // @ts-ignore CRM is CiviCRM's global
    CRM.$(`input[name="candidate_${n}"]`).val(r).trigger('change');
  }, [nomination, rank] as [number, string]);

  // The same rank twice is flagged straight away.
  await setRank(first, '1');
  await setRank(second, '1');
  await expect(page.locator('.election-rank-problem').first()).toContainText('more than one candidate');
  // A vote with no first choice is flagged too.
  await setRank(second, '');
  await setRank(first, '2');
  await expect(page.locator('.election-rank-problem').first()).toContainText('rank 1');
  await setRank(first, '1');
  await setRank(second, '2');
  await expect(page.locator('.election-rank-problem')).toHaveCount(0);

  // The vote is shown for review before anything is saved. The ballot's own words are the forms' (Review Your Vote,
  // Go Back and Change, Submit Vote), so the buttons are found by place and the dialog by its role.
  const submit = page.locator('.crm-election-form-block-container button.crm-button[type=submit]');
  await submit.click();
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await expect(dialog).toContainText('President');
  await expect(dialog.locator('li').first()).toContainText('rank 1');
  await dialog.getByRole('button', { name: 'Go Back and Change' }).click();
  await expect(dialog).toBeHidden();

  // Confirming saves it, and the election page shows what was recorded.
  await submit.click();
  await page.getByRole('dialog').getByRole('button', { name: 'Submit Vote' }).click();
  await expect(page.getByText(/Vote recorded/)).toBeVisible();
  await expect(page.locator('.election-your-vote')).toContainText('President');
  await close();
});

test('closed: voting has closed and says when the results come', async ({ browser }) => {
  moveToStage('results');
  // Results are generated by the scheduled job once the results date is reached: before that, the page says so.
  const voter = await view(browser, 'V05');
  const text = await voter.page.locator('.crm-container').innerText();
  expect(text).toMatch(/Voting closed on .*The results will be published on|The votes have been counted/);
  expect(text).not.toMatch(/Voting has closed|until voting closes|is open until/);
  // The summary is not there yet: one message that says so, with a way back to the election and no error styling.
  await voter.page.goto(personaUrl('V05', 'civicrm/elections/summary'));
  await voter.page.waitForLoadState('networkidle');
  await expect(voter.page.locator('.crm-container')).toContainText('The results are not published yet. They will be published on');
  await expect(voter.page.locator('.crm-container .messages')).toHaveCount(1);
  await expect(voter.page.getByRole('link', { name: 'Back to the election' })).toHaveAttribute('href', /eid=\d+/);
  await voter.close();

  // Once the results are out the summary has the way back, the time zone once, and the election page links to it quietly.
  advanceCouncil('generate');
  const after = await view(browser, 'V05');
  await expect(after.page.getByRole('link', { name: 'View Election Summary' })).toHaveClass(/election-btn-quiet/);
  await after.page.goto(personaUrl('V05', 'civicrm/elections/summary'));
  await after.page.waitForLoadState('networkidle');
  await expect(after.page.getByRole('link', { name: 'Back to the election' })).toHaveClass(/election-btn-quiet/);
  await expect(after.page.locator('.crm-container')).toContainText(/Times are shown in \S+\./);
  // No link in the election's own content opens another window (CiviCRM's "empowered by" footer link is not the election's).
  await expect(after.page.locator('.crm-container a[target=_blank]:not(.crm-public-footer a)')).toHaveCount(0);
  await after.close();
  reseedCouncil();
});
