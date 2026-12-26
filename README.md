# Insights

What your servers and nodes used over hours, days and weeks, and what follows from it, in one plain sentence.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The page Insights of a server with a day of processor, memory, disk, network and players](art/page.webp)

## What you get

A page "Insights" on every server:

- Processor, memory, disk, network and number of players for an hour, a day, a week, a month or a time of your own.
- The same time a week earlier as a thin line below, with "20 % more than a week earlier" in words.
- What happened, at the moment it happened: start, stop, crash, change of version or game, backup, installation, move to another node.
- What was unusual, in a sentence: "Memory was full on 3 evenings."
- When the disk is full if it goes on like this, and how sure that is.

A page for administrators:

- Every node over time, what is promised against what is used, and when it will be full.
- Servers that are far too large or too small, with a proposal.
- The busiest servers by processor, memory, disk, network, players or crashes, and all of it as CSV.

What is not known is a gap in the line, never a zero. A minute in which the panel could not look is the one exception: it gets its share of the traffic the
node counted, so that the totals are right.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/byteprinthq/languages) is installed.

## Every feature in pictures

The servers, the node and all values in the pictures are made up.

### Point at a moment

All charts show the same moment, with the mouse, a finger or the arrow keys. The arrow keys also choose the time above them.

![A week in five charts with the values of one moment above each](art/week.webp)

### Read it as a table

The same values as text, also for screen readers.

![The values of a day as a table](art/table.webp)

### Choose your own time

![Two fields for the beginning and the end above the charts](art/own.webp)

### See your nodes

What each has, uses and has promised, and when it will be full.

![A node with its use, what is promised, and a week in charts](art/nodes.webp)

### Find servers that do not fit

![A list of servers with a proposal for each](art/sizes.webp)

### Find the busiest

![The busiest servers of seven days by processor](art/busiest.webp)

### A small box on the console page

![The last 24 hours of a server in one row](art/box.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="68%" alt="The page Insights in Arabic, laid out right to left"> <img src="art/phone.webp" width="24%" alt="The page Insights in German on a phone">

In Arabic the page runs from right to left, but time in the charts runs from left to right, as in every other language here.

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/byteprinthq/insights/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our free page [Byteprint](https://github.com/byteprinthq/byteprint#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [byp](https://github.com/byteprinthq/byteprint) is our free tool for the machine the panel runs on. It installs, updates and takes back:

    byp install https://github.com/byteprinthq/insights

The scheduler of the panel has to run, as the panel itself needs it. The first values are there after a
minute; sentences that need days say so.

## Settings

Admin, Extensions, Insights:

| Setting | At the start | |
| --- | --- | --- |
| Count players | on | Asks each running game for the number, never for names |
| Small box on the console page | on | For everybody who may see the insights of the server |
| Keep hours and days | one year | Or 90 or 180 days. Minutes stay a day, quarters of an hour two weeks |

## What it costs

Once a minute each node gets **one request** that answers for all of its servers; never one for each server. Measured with 500 servers on five nodes and
60 days of values, on a test machine:

| | |
| --- | --- |
| A look, each minute | 0.2 seconds in the middle, 0.3 every quarter of an hour, 1.4 every hour, 1.8 at most, on a machine that was busy with other things |
| Questions to the database in a look | 40 in the middle, 92 at most |
| Database after 60 days | 227 MB (strips of values 220, days 6, what happened and the rest 11), about 190,000 rows |
| Pages | 6 to 65 ms for a server or the nodes, up to 140 ms for a list of the busiest, in the middle |

After a year the same 500 servers should need roughly 400 MB: that is calculated, not measured. The answer of a node is about 1 KB for each server.

## Rights

| Right | |
| --- | --- |
| `ext.insights.view` | See what the server used and what happened to it |

The owner of a server has it and can give it to helpers. Everybody sees only servers they have. The page for nodes and all servers is for
administrators of the panel.

## With Plans

With the extension Plans you decide per group of eggs whether a server has Insights. Closed means: the page and the box are gone. Collecting goes on, so nothing is
missing when it is opened again. Without Plans nothing changes.

## For other extensions

`\Insights\Insights` gives current and past use, days, proposals and what happened: [docs/for-extensions.md](docs/for-extensions.md).

## What leaves your panel

Nothing. The panel asks your own nodes, and the games on them for their number of players, the way a server list does (Minecraft Java, or Steam's query). Names,
addresses or anything else about players are not kept; a Minecraft server may put some names into its answer, and they are thrown away at once. When a server
ends and nothing explains it, the last lines of its console are read once to tell a stop from a crash, and are not kept.

## Limits

- Players are counted for games that answer Minecraft Java's or Steam's query at the address of the server or its `QUERY_PORT`. Others have no such chart.
- One look a minute: something that lasts seconds is not seen.
- A crash is what ended without anybody or anything stopping it, as far as the panel and the last lines of the console tell. When many servers of a node end
  together, the node is named, not a crash.
- Changes of version are known when the panel itself or an extension writes them into the activity log or changes the game of the server.
- "Full if it goes on like this" needs seven days and draws a straight line. A new map or a clean-up changes it.
- Proposals for memory look at what was taken. Java keeps memory it once took, so a server may need less than it shows. Nothing is changed by itself.

## What was tried how

500 servers over 60 days, a node that is away or answers nonsense, a clock that is set back, summer time, a collector started twice, late and after a day
of standstill, servers that move, are deleted or suspended: with pretended nodes and a clock of the test, on a database of its own. Every address of the
page as owner, helper with and without the right, stranger, guest and administrator: on a real panel. Start, stop, crash and reinstallation: also with a real
container on a real node. Counting players: with pretended games, and on a real node with a Paper server and a Half-Life server with nobody on them;
never with real players. The page was looked at in Roost, dark and light, in English, Arabic and German, in the classic theme of the panel, and on the size
of a phone in Chrome only, also touched by its emulation; the charts also by keyboard, but not with a screen reader and not on a real phone.

## Remove it

    byp remove insights

All values and settings are deleted with it. If you switched it off before, the panel does not tell it that it is being removed, so its tables `insix_…` stay.
`byp` says so when that happens; installing it again and removing it while it is on deletes them. `byp off insights` stops everything and keeps it; the time in
between is a gap.

## Build it yourself

    byp dev

`tests/run.sh <panel>` runs every test on a test panel, one line for each part. Never use it on a panel people need.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
