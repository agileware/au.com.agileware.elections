# Types of elections and options

An election is a set of **positions**, and each position is one of two kinds. How the votes are cast and counted, who may take part and how people get on the ballot are all options you choose when you set the election up. This chapter helps you choose; the other chapters show how to set each one up.

## The two kinds of position

| Kind | What voters do | How it is decided | Set up in |
|---|---|---|---|
| **Position** | Choose candidates for one or more seats | By the election's **voting method** (below) | [How to add a position](admin_add_position.md) |
| **Question** (a referendum question) | Answer a yes or no question (and, if you allow it, abstain) | By a pass threshold and an optional quorum | [Referendum questions](admin_referendum.md) |

One election can hold both kinds. A voter's ballot lists the positions and the questions together, and they can answer any of them or none.

## Voting methods for election positions

The voting method is a setting of the whole election (**Participation** tab). It cannot be changed once people have voted.

| | **Ranked choice** (default) | **Most votes win** |
|---|---|---|
| On the ballot | Voters number the candidates in order of preference (1, 2, 3 ...) | Voters tick up to as many candidates as there are seats |
| How it is counted | Instant-runoff voting: the candidate with the fewest first choices is dropped and their votes move to the voters' next choice, until the seats are filled | The candidates with the most ticks fill the seats |
| Best when | There are several candidates and you want the winner to have broad support | A simple show-of-hands style election, or the same vote as your constitution describes |
| Ties | If candidates are level across the last seat the position is shown as a **tie** and every tied candidate is listed; the extension never picks one of them | |

Both methods work with several seats for a position, with write-ins and with every other option below. See [How to vote](user_vote.md) for what the voter sees, and [How to view election results](user_view_results.md) for the result messages.

## Counting method for a position

In a ranked choice election each position also has a **Counting method**, set when you [add](admin_add_position.md) or edit it. Voters fill in the ballot the same way for both.

| | **Instant-runoff (IRV)** (default) | **Single transferable vote (STV)** |
|---|---|---|
| How it is counted | The candidate with the fewest votes drops out and those ballots move to the next choice, until one candidate has more than half | A candidate is elected on reaching a quota, and votes they did not need move to voters' next choices |
| With several seats | The other seats go to the next highest, so the result is not proportional | Seats are shared in proportion to the votes, so different groups of voters are each represented |
| Best when | There is one seat | There are several seats |

### How the STV count works

1. The **quota** is the number of ballots divided by one more than the number of seats, rounded down, plus 1. With 100 ballots and 3 seats it is 26.
2. Every ballot counts for its first choice. Anyone who reaches the quota is elected.
3. The votes above the quota (the **surplus**) move on. All of the elected candidate's ballots go to their next choice at a reduced **transfer value**: the value each ballot had, multiplied by the surplus and divided by the candidate's votes. This is known as the Weighted Inclusive Gregory method. Surpluses are passed on in the order they arose, and the largest first when several arise at the same time.
4. When there is no surplus to move, the candidate with the fewest votes is excluded and their ballots move to the next choice at the value they had.
5. This repeats until every seat is filled, or only as many candidates remain as there are seats left.

For example, the quota is 100 and A has 200 first choices, all with B next. A's surplus is 100 of 200 votes, so each ballot moves to B worth half a vote. If B also had 50 first choices of their own, B now has 150 votes and a surplus of 50. B's own ballots move on worth 1/3 of a vote, and the ballots from A worth 1/6.

Transfer values are kept as exact fractions, and the votes each candidate receives in a transfer are rounded down to a whole number. ### Ties

Candidates with equal votes are separated by the most recent earlier round where their votes differed. If no round separates them:

- **A tie for the last seat** is not broken. The tied candidates are listed with a **Tied** badge and the organisation decides.
- **A tie over who to exclude**, or whose equal surplus moves first, is drawn by lot, as the Australian Senate rules do. Each draw is shown in the count record.

### The count record

Under each STV position on the results page, **How the result for ... was reached** opens the count record on its own page. It shows the quota and, for every step, what moved, each candidate's votes, the votes not passed on, who was elected or excluded, and any draw. A returning officer can follow it to check the result. It shows totals only, never how one person voted, though in a very small election totals can suggest it. The record is covered by the same fingerprint as the results, so a later change to it is found.

The draw is made once, when the results are generated, so counting the same ballots again could draw differently. The record of the generated results is the official one.

This is not the count used for the Australian Senate, which gives every ballot in a surplus the same transfer value, whatever it was worth on arrival. If your constitution requires the Senate rules, do not use this method.

See [Results](user_view_results.md) for the result messages.

## Getting people onto the ballot

| Option | What it does | Where |
|---|---|---|
| **Nominations by people** (default) | People nominate, others second until the **Required nominations** is reached, and the nominee accepts or declines | [Nominations](user_nominate.md), [Seconding](user_second_nomination.md), [Accepting](user_accept_nomination.md) |
| **Candidates chosen by the organisers** | Turn **Allow people to nominate online** off. There is no nomination form; an administrator adds the candidates | [Candidates](admin_candidates.md) |
| **Write-ins** | A voter names a person who is not on the ballot. The person must accept before voting closes, and then appears on the ballot | [Write-ins](admin_write_ins.md) |

## Who can take part

| Option | What it does |
|---|---|
| **Voting groups** | The groups (and smart groups) with people who may vote |
| **Nominating groups** (optional) | A different set of people may nominate and second. Empty means the voting groups |
| **Candidate groups** (optional) | A different set of people may stand. Empty means the voting groups |
| **Allow people to take part without logging in** | People act through a personal link in an email, without a website login. See [Participating without logging in](setup.md#participating-without-logging-in) |

Typical combinations: a *club* election where everyone in the group can vote, nominate and stand (just *Voting groups*); a *board* election where everyone in the group votes but only people in the *Candidate groups* can stand; an election where only a *Committee* group may nominate.

## Other options

| Option | What it does |
|---|---|
| **Anonymise votes** (**Privacy** tab) | When the results are generated, the link between a person and their ballot is removed |
| **Allow people to change their vote** | A person can vote again until voting closes; the latest vote replaces the earlier one. Works best with write-ins |
| **Required nominations** | How many people must nominate someone before they can stand |
| **Email people about their nominations** | The nominee is emailed when they have enough nominations. See [Emails and scheduled jobs](reference_emails_and_jobs.md) |
| **Display** tab | Show or hide photos, statements, nominators, choose the name format, and set up the results page |

## Choosing

1. *Do people choose between candidates, or answer a question?* Candidates: add **Positions**. A question: add a **Question**. Both: add both.
2. *How should a winner be chosen?* Ranked choice or most votes (one setting per election).
3. *Who gets on the ballot?* People nominate, or the organisers add candidates, and decide whether voters can write people in.
4. *Who takes part?* Choose the groups, and whether people use a personal link.
5. *How private should the ballot be?* Decide on **Anonymise votes** and whether voters can change their vote.

The [workflows chapter](workflows.md) shows what happens for each of these choices from start to finish.
