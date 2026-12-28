# Insights

What your servers and nodes used over hours, days and weeks, and what follows from it, in one plain sentence.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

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

New in 1.1:

- The week as a picture, hour by hour: when the server is fullest, and which hour is good for a restart.
- How smoothly Minecraft runs, if you switch that on.
- Figures of our other extensions, and a ready piece that shows yours on their pages.

What is not known is a gap in the line, never a zero. A minute in which the panel could not look is the one exception: it gets its share of the traffic the
node counted, so that the totals are right.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

## Every feature in pictures

The servers, the node and all values in the pictures are made up.

### Point at a moment

All charts show the same moment, with the mouse, a finger or the arrow keys. The arrow keys also choose the time above them.

![A week in five charts with the values of one moment above each](art/week.webp)

### Read it as a table

The same values as text, also for screen readers.

![The values of a day as a table](art/table.webp)

### See the hours of the week

Each field is one hour, averaged over the last four weeks, in the time zone of whoever looks. Below 24 known hours it says so instead of guessing.

![The hours of a week as fields, the evenings of the weekend the fullest](art/heat.webp)

### See how smoothly Minecraft runs

Paper, Purpur, NeoForge, Forge and the original server since 1.20.3 say how many ticks they manage in a second. Insights asks every five minutes, only
on servers where you switch it on, and only if you may use the console there. Each question leaves three to twelve lines in it. A server that answers none of
the questions is left alone after two rounds.

![Entities and ticks in a second of a day](art/ticks.webp)

### On the first page of other extensions

State, people and the last 24 hours, where you run the game anyway. The tiles choose the chart; seven and thirty days are one press away.

![State, five figures and the chart of a day](art/piece.webp)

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

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/insights/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/insights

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

With 1.1, measured with 100 servers that each have four figures handed in or asked for, every five minutes: 32 MB (the five minutes of eight days, the hours of 90),
12 ms to take in four figures, 10 ms to answer another extension for a day, and nothing at all where no figure is handed in. The ticks of 100 Minecraft servers on
one node took 4 to 6 seconds in the queue every five minutes. The piece for other pages costs 12 KB once it is placed, and 0.3 KB on every other page.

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

## What leaves your panel

Nothing. The panel asks your own nodes, and the games on them for their number of players, the way a server list does (Minecraft Java, or Steam's query). Names,
addresses or anything else about players are not kept; a Minecraft server may put some names into its answer, and they are thrown away at once. When a server
ends and nothing explains it, the last lines of its console are read once to tell a stop from a crash, and are not kept.

## Limits

- Players are counted for games that answer Minecraft Java's or Steam's query at the address of the server or its `QUERY_PORT`. Others have no such chart.
- Ticks come from the words the game writes into its console. Folia and other programs may answer in words Insights does not know:
  then the switch says that this server does not answer. A mod or a plugin that hides these commands does the same.
- The hours of the week need values: a new server has a full picture after a week, and a steady one after four.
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
container on a real node. The ticks: with pretended nodes and games that answer in the words of the programs' own source (Paper, Purpur, NeoForge, Forge, Mojang),
never with a real Minecraft. Figures of other extensions: handed in eight times at once, with names and numbers that are nonsense, and by Palworld and Terraria. Counting players: with pretended games, and on a real node with a Paper server and a Half-Life server with nobody on them;
never with real players. The page was looked at in Roost, dark and light, in English, Arabic and German, in the classic theme of the panel, and on the size
of a phone in Chrome only, also touched by its emulation; the charts also by keyboard, but not with a screen reader and not on a real phone.

## Remove it

    blx remove insights

All values and settings are deleted with it. If you switched it off before, the panel does not tell it that it is being removed, so its tables `insix_…` stay.
`blx` says so when that happens; installing it again and removing it while it is on deletes them. `blx off insights` stops everything and keeps it; the time in
between is a gap.

## Build it yourself

    blx dev

`tests/run.sh <panel>` runs every test on a test panel, one line for each part. Never use it on a panel people need.

## For authors of extensions

Two questions and one element. They are plain events of the panel and a plain HTML element, so nothing has to be imported, and nothing breaks where Insights
is missing, switched off or older: then nobody answers. They stay as they are; new keys may come at any time, and whatever changes its meaning gets a new name.

### Ask for the figures of a server

```php
$day = event('insights.figures', [$user, $server, 'day'])[0] ?? null; // or 'week', 'month'
```

`null` when there is no Insights, or when this person may not see the insights of this server: Insights looks at the rights itself. Otherwise:

```php
[
    'range' => 'day', 'from' => 1782475200, 'to' => 1782561600, 'step' => 900,  // seconds since 1970; 96 points of 15 minutes, 84 of 2 hours, 120 of 6 hours
    'state' => 'running',   // or offline, starting, stopping; null: the node is silent
    'seen' => 1782561540,   // the last look at the server, or null
    'figures' => [
        'people' => ['unit' => 'count', 'limit' => null, 'now' => 3, 'average' => 2.1, 'least' => 0, 'most' => 7, 'points' => [2, null, 3]],
        // processor (percent of one thread), memory and disk (bytes), network (bytes in a second, both ways), and what was handed in
    ],
    'marks' => [['at' => 1782500000, 'kind' => 'start', 'text' => null]],  // what happened, at most 50
]
```

What nobody knows is `null`, never 0, and a figure nobody knows anything about is missing. An answer is up to 50 seconds old, so ask as often as you like.

### Hand in figures of your own

When you know something anyway, hand it in, at most once a minute. Never ask a game only for this without telling its owner.

```php
event('insights.keep', [$server, ['people' => 3, 'frames' => 58.2, 'palworld:bases' => 4]]);
```

- Known names: `people`, `ticks` and `frames` (in a second), `chunks`, `entities`. Everything else is `<id of your extension>:<name>` in small letters, digits
  and `_`, up to 58 characters together. Its word on the page comes from `resources/lang/<language>/insights.php` of your extension, with the name as key;
  without a word it is not shown.
- Numbers from 0 to 1,000,000,000,000. At most twelve names for a server. The same name counts again after 50 seconds. The answer is how many were taken.
- Kept as average, lowest and highest: every five minutes for eight days, every hour for 90 days. `people` becomes part of the values of Insights itself, and it no longer
  asks that game on its own.
- You decide who may cause it: this question looks at no rights.

### Place the state and the chart of 24 hours

Give your page the answer from above and place the element. `createElement` needs no types:

```tsx
import { createElement } from 'react';

{createElement('insights-figures', { server: uuid, show: 'people processor memory', day: JSON.stringify(day) })}
```

- `server`: the whole uuid. `show`: up to six names, in this order; those without any value are left out.
- `day`: the answer as it came, also `null`, which draws nothing. With it the first look costs no request. Leave it out and the element asks by itself.
- It brings its own words in seven languages, light and dark, right to left, phone, keyboard and a text for screen readers, and takes the colours of the panel.
  Give it a place that is at least 18rem wide, and no box of your own around it.

More, such as days, advice and what happened as a PHP class: [docs/for-extensions.md](docs/for-extensions.md).

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
