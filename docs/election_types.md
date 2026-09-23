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

## Senate count for a position

Each position also has its own **Counting method** (set when you [add](admin_add_position.md) or edit it), which can override the election's voting method:

| | **Instant-runoff (IRV)** (default) | **Senate count (STV)** |
|---|---|---|
| How it is counted | As ranked choice above | The proportional single transferable vote count used for the Australian Senate: https://en.wikipedia.org/wiki/Single_transferable_vote. A candidate is elected on reaching a quota of votes; surplus votes and the votes of excluded candidates pass to voters' next preferences |
| Best when | A single seat, or several seats that need not be proportional | Several seats, where you want the result to reflect the spread of voters' preferences rather than one group sweeping every seat |

See [Results](user_view_results.md) for the result messages the Senate count can show.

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
