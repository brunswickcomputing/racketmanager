# RacketManager Domain Model: Bounded Contexts and Ubiquitous Language

This is the reference for *what the business is*. The DDD audits (`ddd-architecture-audit-*.md`) cover *how well the code follows the architecture*. Layering rules are in `architecture.md`. The only earlier context sketch is `archive/tournament-bounded-contexts.md`, which covers tournaments only and is historical.

The model below is derived from `src/php/Domain/`. Where the code does not yet match it, the gap is called out under "Known gaps". Treat it as a living document: update it when a context or term changes.

## 1. Domain overview

RacketManager runs racket-sport (tennis) **competitions** for **clubs**. Clubs enter **teams** into **leagues** and **cups**, which are played over a **season** as **fixtures** made of **rubbers**. Individual **players** also enter **tournaments**. **Results** are reported, checked and turned into **standings**. Entry fees are billed as **charges** and **invoices**.

## 2. Bounded contexts

Folders are under `src/php/Domain/`. Application use cases live in `src/php/Application/<Context>/`.

| Context | Domain folders | Core concepts | Responsibility |
|---|---|---|---|
| **Club** | `Club/` | Club, Club_Player, Club_Role | Clubs, their members (club players), and role holders such as secretary or match secretary. |
| **Player** | `Player/` | Player, User, Player_Age, Player_Ranking, Player_Error | Identity of people and their ranking and age. Includes registration errors raised against a player. |
| **Team** | `Team/` | Team, Team_Naming, Team_Placeholder_Ref/Role | Teams belonging to a club, naming rules, and placeholders for teams not yet known (for example "winner of round 1"). |
| **Competition** | `Competition/`, `Event/`, `League/` | Competition, Event, League, League_Team, Stage, Season_Collection, Seeding_Policy, Standing_Status, Points_Calculator | Definition of competitions and their events (draws and age groups), leagues and tables, scheduling policy, eligibility (age and grade), standings and points. |
| **Season** | `Season/` | Season | The time frame a competition runs in. |
| **Fixture** | `Fixture/`, `Match/` | Fixture, Rubber, Fixture_Status_Policy, Match_Outcome_Policy, Player_Selection_Policy | A scheduled contest between two teams and its sub-matches (rubbers). Covers dates, status transitions, team line-ups and result-entry permission. |
| **Scoring** | `Scoring/` | Score, Set_Score, Set_Normalizer, Result_Calculator, Scoring_Context | Pure scoring rules: set and game scores, normalising and totalling them. |
| **Result** | `Result/` | Result, Results_Checker | Reported results, their confirmation and challenge, and checks on them. |
| **Tournament** | `Tournament/`, `Entrant/` | Tournament, Championship, Tournament_Entry, Entrant (Player or Team), Seed_Rules | Individual-entry knockout competitions: entries, partners, seeding and tournament scheduling. |
| **Finance** | `Finance/` | Charge, Invoice, Fee_Normaliser | What a club or player owes. Charges per competition or tournament, and invoices issued from them. |
| **Communication** | `Communication/` | Message, Results_Report | Messages to users and results reports. |
| **Shared kernel** | `Shared/`, `Value_Objects/`, `Events/`, `Ports/`, `Enums/` | Money, Date_Range, Slug, ids, Clock, domain events | Value objects and building blocks used by every context. Must stay free of business rules for any single context. |

Note: `Application/` also has `Account`, `Auth`, `Login`, `Mail`, `Notification`, `Payment`, `Export` and `General`. These are application or infrastructure concerns (supporting subdomains), not domain contexts of their own.

### Subdomain classification

- **Core:** Competition and scheduling, Fixture and Result, Tournament. This is where the club's differentiating rules live.
- **Supporting:** Club, Player, Team, Season, Scoring.
- **Generic:** Finance (payments), Communication, Account and Auth. Prefer standard solutions.

## 3. Context map (relationships)

- **Competition → Season, Team, Club.** Competition is a *customer* of those contexts. It references them by id.
- **Fixture → Competition (League/Event), Team.** Fixture is downstream. It *conforms* to the competition and team ids and uses `Fixture_Team_Resolver_Interface` to resolve placeholder teams.
- **Scoring → (none).** Scoring is a pure *shared* model used by Fixture and Result.
- **Result → Fixture, Scoring.** Result reports against a fixture and uses the scoring rules.
- **Tournament → Competition, Player, Finance.** Entries are made by players. Entry fees are billed by Finance.
- **Finance → Tournament, Competition, Club.** Finance reacts to entry events (for example `Competition_Entry_Submitted_Event`, `Tournament_Entry_Accepted_Event`). Finance should not be called directly by those contexts.
- **Communication → all.** Communication is a *subscriber* of events (results chased, fixtures rescheduled, entries).

Contexts integrate through ids and **domain events** (section 5), not by holding each other's objects.

## 4. Ubiquitous language (glossary)

Use these terms exactly in code, tests, UI copy and conversation. When a term has a legacy name, prefer the term in the first column.

| Term | Meaning | Legacy or confusable names |
|---|---|---|
| **Club** | A tennis club that owns teams and has members. | |
| **Club player** | A player registered as a member of a club. | `Club_Player` |
| **Club role** | A named responsibility a person holds at a club (for example match secretary). | |
| **Player** | A person who can play. Distinct from a *User* (a WordPress login). | `User` |
| **Team** | A group of players representing a club in a competition. | |
| **Competition** | A named series of play of one type: `league`, `cup` or `tournament` (`Competition_Type`). | |
| **Event** | A division inside a competition, for example Men's Doubles or U12. It carries age and grade rules. In the UI it may also be called a "draw". | Not a calendar event or a *domain event* |
| **League** | A round-robin group of teams within an event, with a table. | "Division" in scheduling code |
| **League team** | A team's participation in a league, with its standing. | `League_Team` |
| **Season** | A period in which competitions are played. | |
| **Stage / Round** | A phase of a competition (for example group stage, quarter-final). | |
| **Final round** | The last round of a knockout competition. | |
| **Seed** | A ranking position given to an entrant so strong entrants do not meet early. | `Seed_Rules`, `Seeding_Policy` |
| **Bye** | A round in which an entrant has no opponent and advances automatically. | |
| **Fixture** | A scheduled contest between two teams. | **`Match` / `Racketmanager_Match`** (legacy, being retired) |
| **Rubber** | One individual or doubles match inside a team fixture. | |
| **Match day** | The week or round number a fixture belongs to. | `Match_Day` |
| **Home / Away** | Sides of a fixture. | |
| **Fixture status** | Lifecycle of a fixture (`Fixture_Status`, `Fixture_Confirmed_Status`, `Fixture_Reset_Status`). | |
| **Outcome** | How a fixture ended (`Match_Outcome`): `complete`, `walkover`, `retired`, `shared`, `rescheduled`, `abandoned`, `withdrawn`, `cancelled`, `invalid`. | |
| **Walkover** | A fixture awarded because one side did not play. | |
| **Result** | The reported scores of a fixture, awaiting or after confirmation. | |
| **Results checker** | A check raised on a submitted result for possible errors, with a status (`Results_Checker_Status`). | |
| **Score / Set score** | Games won per side in a set, and the total of sets. | |
| **Points** | Standing points awarded to a team for a fixture outcome. | |
| **Standing / Table** | Ordered ranking of league teams. | |
| **Entry** | A player's or team's application to take part in a tournament or competition. | |
| **Entrant** | The thing entered: a player or a team (`Player_Entrant`, `Team_Entrant`). | |
| **Partner** | The second player in a doubles entry. | |
| **Withdrawal** | An entrant leaving a competition (`Team_Withdrawn_From_Fixture_Event`, `Tournament_Entry_Withdrawn_Event`). | |
| **Championship** | Knockout format and its settings, for example a tournament's draw structure. | |
| **Charge** | A fee defined for a competition or tournament. | `Charge_Status` |
| **Invoice** | A bill issued to a club or player from one or more charges (`Invoice_Status`: draft, new, issued, final, sent, paid, cancelled). | |
| **Money / Currency** | Amount value object and its currency. | |
| **Eligibility** | Whether a player may play in an event, by age and grade (`Event_Eligibility_Policy`). | |
| **Message** | A notification or communication to users. | |
| **Domain event** | A fact that happened in the domain, named in the past tense. | Not a tennis *Event* |

### Terms that need care

- **Event** has two meanings: a competition division (domain) and a domain event (technical). Always write "domain event" for the latter.
- **Match** is the legacy word for *Fixture*. New code says *Fixture*. `Match_Day`, `Match_Type` and `Match_Outcome` keep the old word and are tracked debt.
- **Player vs User:** a Player is a domain concept. A User is a WordPress account that may or may not map to a player.
- **Team** means a club team in leagues and cups, but a tournament **Entrant** may be a single player or a pair.

## 5. Domain events by context

| Context | Events |
|---|---|
| Club | `Club_Player_Registered_Event` |
| Competition | `Competition_Entry_Submitted_Event`, `Competition_Season_Cascaded_Event` |
| Fixture | `Fixture_Scheduled_Event`, `Fixture_Date_Changed_Event`, `Fixture_Teams_Determined_Event`, `Fixture_Result_Recorded_Event`, `Fixture_Result_Finalized_Event`, `Fixture_Result_Chased_Event`, `Fixture_Result_Approval_Chased_Event`, `Team_Withdrawn_From_Fixture_Event` |
| Tournament | `Tournament_Entry_Submitted_Event`, `Tournament_Entry_Accepted_Event`, `Tournament_Entry_Withdrawn_Event`, `Tournament_Partner_Removed_Event` |
| Finance | `Invoice_Issued_Event` |

Events carry ids and scalars only and are dispatched via `Domain_Event_Dispatcher_Interface`. Event classes are in each context's `Events/` folder.

## 6. Aggregates (current)

Aggregate roots, by the entities that carry state and guard invariants: `Club`, `Player`, `Team`, `Competition`, `Event`, `League`, `Season`, `Fixture` (owns its `Rubber`s), `Result`, `Tournament`, `Tournament_Entry`, `Charge`, `Invoice`, `Message`. Aggregates reference each other by id.

## 7. Known gaps

- Folder names do not match contexts one to one. For example, Competition covers `Competition/`, `Event/` and `League/`, and Fixture covers `Fixture/` and `Match/`.
- The legacy "Match" naming remains in the Domain, in the DTOs and in the database schema (`database-schematic.md`).
- `Competition` and `Event` are large and mix configuration with scheduling. A future split into Competition Setup and Scheduling is possible but not agreed.
- Services in `src/php/Services/` still hold business rules that belong to the contexts above (audit finding APP-7).

## 8. Maintaining this document

- Add a term here when you introduce a new domain concept, and rename code when the glossary and the code disagree.
- New domain code goes in the context folder that owns it. If none fits, discuss the context here first.
- Cite this document from audit reports instead of re-deriving the contexts.
