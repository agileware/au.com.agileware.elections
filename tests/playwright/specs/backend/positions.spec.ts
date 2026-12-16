import { test, expect, civiAdminUrl, expectNoPhpOutput } from '../../fixtures/base';
import { frontUrl } from '../../fixtures/cms';
import { civiApi4, civiEval } from '../../fixtures/civi';
import { addNomination, addPosition, createElection, createMembers, day, nm, positionNames, removeRunData, removeRunMembers, startElection } from '../../fixtures/data';

test.afterAll(() => {
  removeRunData();
  removeRunMembers();
});

const listUrl = (electionId: number) => civiAdminUrl('civicrm/elections/positions', { reset: 1, eid: electionId });

test.describe('Election positions (SearchKit list)', () => {
  test('shows the positions in order and the old address still works', async ({ adminPage }) => {
    const id = createElection(nm('Positions list'));
    addPosition(id, 'Alpha', 1);
    addPosition(id, 'Beta', 2, 2);
    await adminPage.goto(listUrl(id));
    await expect(adminPage.getByRole('heading', { name: 'Positions', exact: true })).toBeVisible();
    const rows = adminPage.locator('crm-search-display-table tbody tr');
    await expect(rows).toHaveCount(2);
    await expect(rows.nth(0)).toContainText('Alpha');
    await expect(rows.nth(1)).toContainText('Beta');
    await expect(rows.nth(0).locator('.crm-draggable')).toBeVisible();
    await expect(adminPage.getByRole('link', { name: 'Add Position' })).toBeVisible();
    await expectNoPhpOutput(adminPage);
  });

  test('each row has Edit, Duplicate and Delete naming the position, and the heading says Position type', async ({ adminPage }) => {
    const id = createElection(nm('Positions actions'));
    addPosition(id, 'Alpha', 1);
    await adminPage.goto(listUrl(id));
    const row = adminPage.locator('crm-search-display-table tbody tr').first();
    await expect(row.locator('td.crm-search-col-type-buttons a')).toHaveText(['Edit', 'Duplicate', 'Delete']);
    for (const action of ['Edit', 'Duplicate', 'Delete']) {
      await expect(row.getByRole('link', { name: `${action} Alpha` })).toBeVisible();
    }
    await expect(row.locator('td.crm-search-col-type-buttons a.btn-danger')).toHaveText(['Delete']);
    await expect(adminPage.getByRole('columnheader', { name: 'Position type' })).toBeVisible();
    await expect(row).toContainText('Position');
    await row.getByRole('link', { name: 'Edit Alpha' }).click();
    await expect(adminPage).toHaveURL(/positions(%2F|\/)create.*epid/);
    await expect(adminPage.getByRole('button', { name: 'Submit' })).toBeVisible();
  });

  test('the drag handle is named and a row can be moved from the keyboard', async ({ adminPage }) => {
    const id = createElection(nm('Positions keys'));
    addPosition(id, 'Alpha', 1);
    addPosition(id, 'Beta', 2);
    addPosition(id, 'Gamma', 3);
    await adminPage.goto(listUrl(id));
    const rows = adminPage.locator('crm-search-display-table tbody tr');
    await expect(rows).toHaveCount(3);
    await expect(rows.nth(0).locator('.crm-draggable')).toHaveAttribute('aria-label', 'Drag to reorder');
    await expect(rows.nth(0).getByRole('button', { name: 'Move up Alpha' })).toBeDisabled();
    await expect(rows.nth(2).getByRole('button', { name: 'Move down Gamma' })).toBeDisabled();

    await rows.nth(0).getByRole('button', { name: 'Move down Alpha' }).click();
    await expect.poll(() => positionNames(id), { timeout: 15000 }).toEqual(['Beta', 'Alpha', 'Gamma']);
    await expect(adminPage.getByRole('status').filter({ hasText: 'Alpha moved to place 2 of 3.' })).toHaveCount(1);
    await adminPage.reload();
    await expect(adminPage.locator('crm-search-display-table tbody tr').first()).toContainText('Beta');
  });

  test('a list with no positions says what to do', async ({ adminPage }) => {
    const id = createElection(nm('Positions none'));
    await adminPage.goto(listUrl(id));
    await expect(adminPage.getByText('There are no positions yet. Select Add Position to add one.')).toBeVisible();
  });

  test('dragging a row changes the order and it is kept', async ({ adminPage }) => {
    const id = createElection(nm('Positions drag'));
    addPosition(id, 'Alpha', 1);
    addPosition(id, 'Beta', 2);
    addPosition(id, 'Gamma', 3);
    await adminPage.goto(listUrl(id));
    const rows = adminPage.locator('crm-search-display-table tbody tr');
    await expect(rows).toHaveCount(3);

    // Themes with a tall header (Drupal Olivero) put the table below the fold: bring the rows into view.
    await adminPage.waitForLoadState('networkidle');
    await rows.nth(1).evaluate((el) => el.scrollIntoView({ block: 'center' }));
    await adminPage.waitForTimeout(500); // let the layout settle (messages and placeholders above the table move it)
    const handle = rows.nth(2).locator('.crm-draggable');
    const from = (await handle.boundingBox())!;
    const top = (await rows.nth(0).boundingBox())!;
    await adminPage.mouse.move(from.x + 5, from.y + 5);
    await adminPage.mouse.down();
    // Move up in small steps so the list re-orders under the pointer as a person would drag it.
    for (let y = from.y; y > top.y - 30; y -= 10) {
      await adminPage.mouse.move(from.x + 5, y, { steps: 2 });
      await adminPage.waitForTimeout(40);
    }
    await adminPage.mouse.up();

    await expect.poll(() => positionNames(id), { timeout: 15000 }).toEqual(['Gamma', 'Alpha', 'Beta']);
    await adminPage.reload();
    await expect(adminPage.locator('crm-search-display-table tbody tr').first()).toContainText('Gamma');
  });

  test('a position name can be edited in place', async ({ adminPage }) => {
    const id = createElection(nm('Positions edit'));
    addPosition(id, 'Old name', 1);
    await adminPage.goto(listUrl(id));
    const row = adminPage.locator('crm-search-display-table tbody tr').first();
    await row.locator('[data-field-name="name"] .crm-editable-enabled').click();
    await row.locator('input[type="text"]').fill('New name');
    // While the name is edited the move buttons still name the row by its name, not by the editor's buttons.
    await expect(row.getByRole('button', { name: 'Move up Old name' })).toBeVisible();
    await row.getByRole('button', { name: 'Save', exact: true }).click();
    await expect.poll(() => positionNames(id)).toEqual(['New name']);
  });

  test('a position can be duplicated and deleted', async ({ adminPage }) => {
    const id = createElection(nm('Positions copy'));
    addPosition(id, 'Chair', 1);
    await adminPage.goto(listUrl(id));
    await adminPage.locator('crm-search-display-table tbody tr', { hasText: 'Chair' }).getByRole('link', { name: 'Duplicate' }).click();
    await adminPage.locator('.ui-dialog').getByRole('button', { name: 'Duplicate' }).click();
    await expect(adminPage.locator('crm-search-display-table tbody tr', { hasText: 'Copy of Chair' })).toBeVisible();
    expect(positionNames(id)).toEqual(['Chair', 'Copy of Chair']);

    // On some themes the page's own sticky bars cover the row's buttons: click the link itself.
    const copyRow = adminPage.locator('crm-search-display-table tbody tr', { hasText: 'Copy of Chair' });
    await copyRow.getByRole('link', { name: 'Delete' }).evaluate((el) => (el as HTMLElement).click());
    await adminPage.locator('.ui-dialog').getByRole('button', { name: 'Delete' }).click();
    await expect(adminPage.locator('crm-search-display-table tbody tr', { hasText: 'Copy of Chair' })).toHaveCount(0);
    expect(positionNames(id)).toEqual(['Chair']);
  });
});

test.describe('Counting method', () => {
  test('a position can choose STV, and the list shows it', async ({ adminPage }) => {
    const id = createElection(nm('Positions counting'));
    await adminPage.goto(civiAdminUrl('civicrm/elections/positions/create', { reset: 1, eid: id }));
    await expect(adminPage.locator('#counting_method')).toHaveValue('irv');
    await adminPage.locator('#name').fill('Council');
    await adminPage.locator('#quantity').fill('2');
    await adminPage.locator('#sortorder').fill('1');
    await adminPage.locator('#counting_method').selectOption('stv');
    await adminPage.getByRole('button', { name: 'Submit' }).click();

    const [position] = civiApi4<any[]>('ElectionPosition.get', { select: ['counting_method'], where: [['election_id', '=', id]] });
    expect(position.counting_method).toBe('stv');

    await adminPage.goto(civiAdminUrl('civicrm/elections/positions', { reset: 1, eid: id }));
    await expect(adminPage.getByRole('columnheader', { name: 'Counting method' })).toBeVisible();
    await expect(adminPage.locator('crm-search-display-table tbody tr').first()).toContainText('Single transferable vote (STV)');
  });

  test('the counting method field gives way to the question fields, like seats does', async ({ adminPage }) => {
    const id = createElection(nm('Positions counting question'));
    await adminPage.goto(civiAdminUrl('civicrm/elections/positions/create', { reset: 1, eid: id }));
    await expect(adminPage.locator('#counting_method')).toBeVisible();
    await adminPage.locator('#position_type').selectOption('referendum');
    await expect(adminPage.locator('#counting_method')).toBeHidden();
  });

  test('a "Most votes win" election has no counting method field, and a position still saves', async ({ adminPage }) => {
    const id = createElection(nm('Positions counting most votes'));
    civiApi4('Election.update', { values: { voting_method: 'plurality' }, where: [['id', '=', id]] });
    await adminPage.goto(civiAdminUrl('civicrm/elections/positions/create', { reset: 1, eid: id }));
    await expect(adminPage.locator('#name')).toBeVisible();
    await expect(adminPage.locator('#counting_method')).toHaveCount(0);
    await adminPage.locator('#name').fill('Council');
    await adminPage.locator('#sortorder').fill('1');
    await adminPage.getByRole('button', { name: 'Submit' }).click();
    await expect(adminPage.locator('crm-search-display-table tbody tr').first()).toContainText('Council');
  });

  test('an STV position elects and says so on the results page', async ({ adminPage, browser, baseURL }) => {
    const { groupId, ids } = createMembers(['Alpha', 'Beta', 'Gamma', 'Voter1', 'Voter2', 'Voter3']);
    const id = createElection(nm('Positions STV results'), { groupId });
    const positionId = addPosition(id, 'Council', 1, 2);
    civiApi4('ElectionPosition.update', { values: { counting_method: 'stv' }, where: [['id', '=', positionId]] });
    const nominationIds: Record<string, number> = {};
    for (const name of ['Alpha', 'Beta', 'Gamma']) {
      nominationIds[name] = addNomination(positionId, ids[name], { eligible: true, accepted: true });
    }
    startElection(id);
    civiApi4('Election.update', {
      values: { advertise_candidates_date: day(-3), voting_start_date: day(-1), voting_end_date: day(5), result_date: day(6), nomination_end_date: day(-4) },
      where: [['id', '=', id]],
    });

    const vote = (voter: string, order: string[]) => {
      const votes = order.map((name, rank) => `['election_nomination_id' => ${nominationIds[name]}, 'rank' => ${rank + 1}]`).join(', ');
      civiEval(`civicrm_api3('ElectionVote', 'addvotes', ['election_id' => ${id}, 'member_id' => ${ids[voter]}, 'votes' => [${votes}]]);`);
    };
    vote('Voter1', ['Alpha', 'Beta', 'Gamma']);
    vote('Voter2', ['Alpha', 'Gamma', 'Beta']);
    vote('Voter3', ['Beta', 'Alpha', 'Gamma']);

    civiApi4('Election.update', { values: { voting_end_date: day(-1), result_date: day(-1) }, where: [['id', '=', id]] });
    civiEval(`(new CRM_Elections_Helper_Results())->generateResult(${id}, 0);`);

    await adminPage.goto(civiAdminUrl('civicrm/elections/view', { reset: 1, eid: id }));
    await expect(adminPage.locator('.election-result-position', { hasText: 'Council' })).toContainText('Elected by single transferable vote (STV), a proportional count');

    // The count record is a page of its own, linked from the results.
    await expect(adminPage.locator('.election-count-record')).toHaveCount(0);
    await adminPage.getByRole('link', { name: 'How the result for Council was reached' }).click();
    const record = adminPage.locator('.election-count-record');
    await expect(record).toContainText('Votes needed to win a seat (the quota): 2.');
    await expect(record.getByRole('heading', { name: 'Step 1: First choices' })).toBeVisible();
    await expectNoPhpOutput(adminPage);

    // People on a personal link can read it; someone with neither a login nor a link cannot.
    civiApi4('Election.update', { values: { allow_checksum_access: true }, where: [['id', '=', id]] });
    const checksum = civiEval(`echo CRM_Contact_BAO_Contact_Utils::generateChecksum(${ids['Voter1']});`).trim();
    const visitor = await browser.newContext({ storageState: { cookies: [], origins: [] }, baseURL });
    const page = await visitor.newPage();
    await page.goto(frontUrl('civicrm/elections/count', { reset: 1, eid: id, cid: ids['Voter1'], cs: checksum }));
    await expect(page.locator('.election-count-record')).toContainText('Step 1: First choices');
    await visitor.clearCookies();
    await page.goto(frontUrl('civicrm/elections/count', { reset: 1, eid: id }));
    await expect(page.locator('.election-count-record')).toHaveCount(0);
    await visitor.close();
  });
});

test.describe('Referendum questions', () => {
  test('a question is added with its wording, threshold and quorum, and the position fields give way to the question fields', async ({ adminPage }) => {
    const id = createElection(nm('Positions question'));
    await adminPage.goto(civiAdminUrl('civicrm/elections/positions/create', { reset: 1, eid: id }));
    await expect(adminPage.locator('#quantity')).toBeVisible();
    await expect(adminPage.locator('#yes_label')).toBeHidden();

    await adminPage.locator('#position_type').selectOption('referendum');
    await expect(adminPage.locator('#quantity')).toBeHidden();
    await expect(adminPage.locator('#yes_label')).toBeVisible();
    await adminPage.locator('#name').fill('Adopt the new constitution?');
    await adminPage.locator('#sortorder').fill('1');
    await adminPage.locator('#yes_label').fill('For');
    await adminPage.locator('#no_label').fill('Against');
    await adminPage.locator('#abstain_label').fill('Abstain');
    await adminPage.locator('#pass_threshold_choice').selectOption('66.67');
    await adminPage.locator('#quorum_percent').fill('40');
    await adminPage.locator('#resolution_text').fill('That the constitution be replaced.');
    await adminPage.getByRole('button', { name: 'Submit' }).click();

    await expect.poll(() => civiApi4<any[]>('ElectionPosition.get', { select: ['position_type', 'pass_threshold', 'quorum_percent', 'resolution_text'], where: [['election_id', '=', id]] }).length).toBe(1);
    const [position] = civiApi4<any[]>('ElectionPosition.get', { select: ['id', 'position_type', 'pass_threshold', 'quorum_percent', 'resolution_text'], where: [['election_id', '=', id]] });
    expect(position.position_type).toBe('referendum');
    expect(Number(position.pass_threshold)).toBeCloseTo(66.67);
    expect(Number(position.quorum_percent)).toBe(40);
    const options = civiApi4<any[]>('ElectionOption.get', { select: ['kind', 'label'], where: [['election_position_id', '=', position.id]], orderBy: { weight: 'ASC' } });
    expect(options.map((o) => `${o.kind}:${o.label}`)).toEqual(['yes:For', 'no:Against', 'abstain:Abstain']);

    // The list says which row is a question.
    await adminPage.goto(listUrl(id));
    await expect(adminPage.locator('crm-search-display-table tbody tr').first()).toContainText('Question');
    await expectNoPhpOutput(adminPage);
  });

  test('an active election opens a read-only list with nothing to change', async ({ adminPage }) => {
    const id = createElection(nm('Positions active'));
    addPosition(id, 'Alpha', 1);
    addPosition(id, 'Beta', 2);
    startElection(id);
    await adminPage.goto(listUrl(id));
    await expect(adminPage).toHaveURL(/position-list-active/);
    await expect(adminPage.getByText('They cannot be changed because the election is locked: it is active and nominations have started.')).toBeVisible();
    const rows = adminPage.locator('crm-search-display-table tbody tr');
    await expect(rows).toHaveCount(2);
    await expect(rows.nth(0)).toContainText('Alpha');
    await expect(adminPage.locator('crm-search-display-table .crm-draggable')).toHaveCount(0);
    // Add Position keeps its place, switched off, with the reason.
    await expect(adminPage.getByRole('link', { name: 'Add Position' })).toHaveCount(0);
    await expect(adminPage.locator('.election-action-disabled', { hasText: 'Add Position' })).toContainText('Positions cannot be changed while the election is locked.');
    // Switched off, it is still the same size as the buttons beside it.
    const [backBox, offBox] = [await adminPage.getByRole('link', { name: 'Back', exact: true }).boundingBox(), await adminPage.locator('.election-action-disabled').boundingBox()];
    expect(Math.abs(backBox!.height - offBox!.height)).toBeLessThanOrEqual(1);
    await expect(adminPage.getByRole('link', { name: 'Duplicate' })).toHaveCount(0);
    await expect(adminPage.getByRole('link', { name: 'Delete' })).toHaveCount(0);
    await expect(adminPage.getByText('Drag a row to change the order')).toHaveCount(0);
    await expect(adminPage.getByRole('link', { name: 'Back', exact: true })).toBeVisible();
    await expect(adminPage.getByRole('link', { name: 'Back to Manage Elections' })).toBeVisible();
    await expectNoPhpOutput(adminPage);
  });

  test('a stale editable page explains why a drag is refused', async ({ adminPage, allowedProblems }) => {
    allowedProblems.push(/./);
    const id = createElection(nm('Positions stale'));
    addPosition(id, 'Alpha', 1);
    addPosition(id, 'Beta', 2);
    addPosition(id, 'Gamma', 3);
    await adminPage.goto(listUrl(id));
    const rows = adminPage.locator('crm-search-display-table tbody tr');
    await expect(rows).toHaveCount(3);
    // Themes with a tall header (Drupal Olivero) put the table below the fold: bring the rows into view.
    await adminPage.waitForLoadState('networkidle');
    await rows.nth(1).evaluate((el) => el.scrollIntoView({ block: 'center' }));
    // The election starts while the page is open.
    startElection(id);
    await adminPage.waitForTimeout(500);
    const from = (await rows.nth(2).locator('.crm-draggable').boundingBox())!;
    const top = (await rows.nth(0).boundingBox())!;
    await adminPage.mouse.move(from.x + 5, from.y + 5);
    await adminPage.mouse.down();
    for (let y = from.y; y > top.y - 30; y -= 10) {
      await adminPage.mouse.move(from.x + 5, y, { steps: 2 });
      await adminPage.waitForTimeout(40);
    }
    await adminPage.mouse.up();
    await expect(adminPage.getByText('This election is active, so its positions cannot be changed.').first()).toBeVisible();
    await expect(adminPage.getByText('Sorry an error occurred')).toHaveCount(0);
    expect(positionNames(id)).toEqual(['Alpha', 'Beta', 'Gamma']);
  });
});
