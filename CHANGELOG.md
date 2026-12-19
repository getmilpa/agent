# Changelog

## [0.1.0](https://github.com/getmilpa/agent/compare/v0.55.0...v0.1.0) (2026-12-19)


### ⚠ BREAKING CHANGES

* the raw door to done closes — completeTodo is the only path (greenhouse decisions/0183) ([#75](https://github.com/getmilpa/agent/issues/75))
* milpa/agent now depends on milpa/command (>=0.17) so the comparison happens in one place; Session gains a named ctor parameter.

### Features

* a compensation cites its call instead of copying its arguments ([#87](https://github.com/getmilpa/agent/issues/87)) ([ec3bd9a](https://github.com/getmilpa/agent/commit/ec3bd9a7d4620f341c4e864109dde131215de3fd))
* a composition that lowers a ceiling is recorded as a fact ([#37](https://github.com/getmilpa/agent/issues/37)) ([4e5af0d](https://github.com/getmilpa/agent/commit/4e5af0d68d9a3eca009bf255286c108eb1ddee45))
* a cut result says how long it really was ([#22](https://github.com/getmilpa/agent/issues/22)) ([dfb0090](https://github.com/getmilpa/agent/commit/dfb0090af40ec267ab73488deab91f8008ce2737))
* a declared confirmation is a session confirmation, not a per-call signature ([#64](https://github.com/getmilpa/agent/issues/64)) ([f716853](https://github.com/getmilpa/agent/commit/f7168533ad47c18cb18336952ff5acc91e93518b))
* a grant carries an envelope; allows() and decide() judge the composed call against it ([72cbc88](https://github.com/getmilpa/agent/commit/72cbc888d3e4259cc098c1afd69ae06771973af9))
* a paused governed sequence is a first-class session fact ([#53](https://github.com/getmilpa/agent/issues/53)) ([66fa84c](https://github.com/getmilpa/agent/commit/66fa84c2ea3bf8d4d9c2677bb379a912a8bf9427))
* a session stores the signed assertion that names its owner ([#35](https://github.com/getmilpa/agent/issues/35)) ([5239361](https://github.com/getmilpa/agent/commit/52393614629950d32780ea786a638c3a86e9a496))
* a trial runs without consent when its composed profile fits the trial ceiling AND is confined ([#43](https://github.com/getmilpa/agent/issues/43)) ([afcfaa1](https://github.com/getmilpa/agent/commit/afcfaa16e151045c098ef29c8c4f60328dffe7c3))
* activity is a projection, not a gap ([27f64a8](https://github.com/getmilpa/agent/commit/27f64a8ab932e40ae41eaa577416e9275d4c4e6e))
* an empty --first lifts the standing obligation — and the lift ends the discipline ([a45c5cc](https://github.com/getmilpa/agent/commit/a45c5ccfd4a14b894aab17e0b1f1ccef6f2f0fcf))
* an event that declares the effect happened, and keeps two identities apart ([#25](https://github.com/getmilpa/agent/issues/25)) ([daed434](https://github.com/getmilpa/agent/commit/daed4347af0c95b29d1caff61d0b756b77969807))
* an evidence receipt declares its scope and freshness is derived ([#81](https://github.com/getmilpa/agent/issues/81)) ([b4d3e8b](https://github.com/getmilpa/agent/commit/b4d3e8b2846ef140f0d0ec7513a68be0c8d10ea0))
* cards carry lineage and answering projects — the board's source becomes fully legible ([6ff38bd](https://github.com/getmilpa/agent/commit/6ff38bdebb15e297da275385d71dd1230da37b24))
* **channel:** un mensaje entre sesiones del mismo árbol, como evento del stream ([44275db](https://github.com/getmilpa/agent/commit/44275db6e2feb469ac2ac6acb9c3789960df4eb7))
* declare each session window message class ([#33](https://github.com/getmilpa/agent/issues/33)) ([dfef1c8](https://github.com/getmilpa/agent/commit/dfef1c898ed7522841c43bc0da0e9c030b0f7154))
* distinguish diagnostic novelty from positive verification ([24e2f34](https://github.com/getmilpa/agent/commit/24e2f346c9b8b5e4b3b9dc45872449067c93c83a))
* distinguish recorded results from producer reinvocation ([9771653](https://github.com/getmilpa/agent/commit/9771653522d43410700cd7c163d72f9f25f34bfe))
* evidence reads a predicate, not only a producer ([#79](https://github.com/getmilpa/agent/issues/79)) ([a3fa939](https://github.com/getmilpa/agent/commit/a3fa939916ed77f7272905f0aa5bc2ce25e8ef81))
* evidence-backed work state and truncation honesty in session facts ([#71](https://github.com/getmilpa/agent/issues/71)) ([3cc0991](https://github.com/getmilpa/agent/commit/3cc099118c2b0ca88ae965d78ccc5c5c7125187e))
* la proyección de una herramienta llamada lleva su resultado ([f9d04e7](https://github.com/getmilpa/agent/commit/f9d04e70e72c7b0878cf0183c5dd173d89bf1789))
* la sesion registra linaje, origen y que paso con lo que quedo abierto ([0e581cc](https://github.com/getmilpa/agent/commit/0e581cca770b95442b1376c50ec453cafa1a2d6f))
* milpa/agent — sesiones largas como stream de eventos ([a8cfb43](https://github.com/getmilpa/agent/commit/a8cfb4352f26cb570513c52cea4ab2416c4d4ee8))
* narrow session-fact queries for cheap recovery ([#67](https://github.com/getmilpa/agent/issues/67)) ([d1e4d58](https://github.com/getmilpa/agent/commit/d1e4d580f1f6c49c68adffb604fde5335cce77c8))
* per-session evidence ledger grounding a todo's done ([#66](https://github.com/getmilpa/agent/issues/66)) ([a548a78](https://github.com/getmilpa/agent/commit/a548a78f539e7be6614836c81c4cf8f5a7261440))
* preserve operational facts across compaction ([#69](https://github.com/getmilpa/agent/issues/69)) ([56654d3](https://github.com/getmilpa/agent/commit/56654d3193f4b0e7523d7a57ff02e76d82de312a))
* preserve resident history and prerequisite outcomes ([749488e](https://github.com/getmilpa/agent/commit/749488e40efa5682462352eb08cff47549be7a2a))
* ProgressReceipt — semantic progress per call, derived from the stream (greenhouse decisions/0185) ([#77](https://github.com/getmilpa/agent/issues/77)) ([d40439a](https://github.com/getmilpa/agent/commit/d40439a3f3f946dbfbe44f51d6fc5617c41fd320))
* project session state reads and share repeated model input ([#148](https://github.com/getmilpa/agent/issues/148)) ([6de933a](https://github.com/getmilpa/agent/commit/6de933a8bd3074a780493005007de85751594671))
* **projector:** the board's unit of work is the assistant turn — boardCards folds the stream into one card per turn ([#47](https://github.com/getmilpa/agent/issues/47)) ([1a1a1d9](https://github.com/getmilpa/agent/commit/1a1a1d98f7b842fe454aab6f93ff97176a67ade3))
* **projector:** the executed operation is itself a board card — the board stops costing the agent attention ([#45](https://github.com/getmilpa/agent/issues/45)) ([04b38a7](https://github.com/getmilpa/agent/commit/04b38a7f97e8409937e6e65f69369e9657243eba))
* questions carry a reason code, and decisions inherit reason and why ([0c3c7b5](https://github.com/getmilpa/agent/commit/0c3c7b51eb6cd7916642469ef6a81b68b2873d47))
* read mixed session logs and keep versioned writes opt-in ([#150](https://github.com/getmilpa/agent/issues/150)) ([a6c52b0](https://github.com/getmilpa/agent/commit/a6c52b0133f8798ffed4b259cf31fdbe2156911c))
* record observed effects for session progress ([709c58a](https://github.com/getmilpa/agent/commit/709c58afde5a3682f4c004f4907d899996322697))
* record observed effects for session progress (0346/0663) ([b12278d](https://github.com/getmilpa/agent/commit/b12278d21ff93f12714c7155529cdc71ca9fb34a))
* record what a model call cost as its own session.model_returned event ([#55](https://github.com/getmilpa/agent/issues/55)) ([08d66d6](https://github.com/getmilpa/agent/commit/08d66d6441789d7b50907f2a6e0a5a1a67dda06d))
* record what a model call reasoned as its own session event ([#62](https://github.com/getmilpa/agent/issues/62)) ([0a4634c](https://github.com/getmilpa/agent/commit/0a4634c2b3c44c25487d12e16bd229a233e8d0f3))
* retain explicit model response format in native intake (greenhouse 0421) ([e777570](https://github.com/getmilpa/agent/commit/e7775708b7b6c8a8b0ecdacc7de9e8f961921c3d))
* retain observed provider output limits in model intake ([a1a2809](https://github.com/getmilpa/agent/commit/a1a2809966a8438394066a32c771b90eb2d11092))
* **session:** a run's end is a typed fact, and an answer carries its object ([#109](https://github.com/getmilpa/agent/issues/109)) ([068d91b](https://github.com/getmilpa/agent/commit/068d91b4dde4830d81c3b11b0117a31c1da0f48f))
* **session:** read who opened a session without reading the session ([#117](https://github.com/getmilpa/agent/issues/117)) ([43673b1](https://github.com/getmilpa/agent/commit/43673b148f7f959ab0487826798f5885bc666857))
* SessionStore::loadAll() reconstructs every session in one log read ([cc29f28](https://github.com/getmilpa/agent/commit/cc29f28be1e2ca40c3bcb85f30731b0024a475d9))
* SessionStore::loadAll() reconstructs every session in one log read ([989edd1](https://github.com/getmilpa/agent/commit/989edd1493cedbb15394523aad6fcb9fb89cbba4))
* **session:** the opening event records who started the session ([#89](https://github.com/getmilpa/agent/issues/89)) ([664b9f1](https://github.com/getmilpa/agent/commit/664b9f192074ba08cdd6c1922f27e5638717ea88))
* **session:** the session keeps the receipt of the signature that opened its sequence ([#113](https://github.com/getmilpa/agent/issues/113)) ([57e0500](https://github.com/getmilpa/agent/commit/57e0500b82e8a3c8f8f039628193a71be8aa1a98))
* **store:** SessionStore::stream exposes raw events for the board's per-turn fold; retire the per-event operation card ([#49](https://github.com/getmilpa/agent/issues/49)) ([9b20f98](https://github.com/getmilpa/agent/commit/9b20f98a300ba80e9ff3f82491f4165ee6d3bdbc))
* the cap belongs to the window, so the log keeps what the tool answered ([#23](https://github.com/getmilpa/agent/issues/23)) ([37d1070](https://github.com/getmilpa/agent/commit/37d10701affdf76a51b35c10d5a93d834c4e0de0))
* the execution receipt can say where the operation ran and what state it left ([#121](https://github.com/getmilpa/agent/issues/121)) ([1631fa6](https://github.com/getmilpa/agent/commit/1631fa6db0a9096fb0b14a86013a7d368798e460))
* the omission says which fact it was read from ([#21](https://github.com/getmilpa/agent/issues/21)) ([4df322b](https://github.com/getmilpa/agent/commit/4df322bd717749939b3444c8597692b8fc399fc2))
* the raw door to done closes — completeTodo is the only path (greenhouse decisions/0183) ([#75](https://github.com/getmilpa/agent/issues/75)) ([1614e2d](https://github.com/getmilpa/agent/commit/1614e2d813ac77b440739fa1e4922e79bff3eb1a))
* the session gate governs egress, not mutation alone ([0f30861](https://github.com/getmilpa/agent/commit/0f30861293215216c29ebb08d29511378157eb5a))
* the session gate governs egress, not mutation alone ([2d08288](https://github.com/getmilpa/agent/commit/2d082881057d92ba069ff49ab995e070f733b04c))
* the session goal can change mid-session — session.goal_changed, SessionStore::setGoal (greenhouse decisions/0202) ([#85](https://github.com/getmilpa/agent/issues/85)) ([e891a93](https://github.com/getmilpa/agent/commit/e891a9381e23247e91a4000f642368a1e45d289a))
* the store offers its observation instead of handing out the stream ([#19](https://github.com/getmilpa/agent/issues/19)) ([401807f](https://github.com/getmilpa/agent/commit/401807f9562f316d8baff0e5137a78267066a1f4))
* the stream records what the agent was GIVEN, not only what it did ([#17](https://github.com/getmilpa/agent/issues/17)) ([f172864](https://github.com/getmilpa/agent/commit/f1728644176c78d478d0e2be2fec73007467a59c))
* the stream records whether a call only ASKED ([#24](https://github.com/getmilpa/agent/issues/24)) ([0ec1168](https://github.com/getmilpa/agent/commit/0ec116866608f95794cd8620d2e9b8e2b14f984b))
* the system prompt becomes a fact appended when it changes ([#28](https://github.com/getmilpa/agent/issues/28)) ([6361d87](https://github.com/getmilpa/agent/commit/6361d878acebe215ecd6f4a475643986496a7736))
* the withheld is read from its declaration, never subtracted ([#20](https://github.com/getmilpa/agent/issues/20)) ([5b879fa](https://github.com/getmilpa/agent/commit/5b879fa0f342f68ee9aee4fb525ebcdc5b3c33f6))
* whole-window budget for composition and compaction ([#73](https://github.com/getmilpa/agent/issues/73)) ([7f7635b](https://github.com/getmilpa/agent/commit/7f7635be8f6b35573c798a2c9a46cd5a0789cbf1))
* WorkSnapshot — where the work stands, derived from the session stream ([#83](https://github.com/getmilpa/agent/issues/83)) ([004b66d](https://github.com/getmilpa/agent/commit/004b66dd3d2222743ae8dc9f31efe2e4a69e2ca7))


### Bug Fixes

* a permission question offers yes/no, the language it is asked in ([#118](https://github.com/getmilpa/agent/issues/118)) ([6d506bf](https://github.com/getmilpa/agent/commit/6d506bf29939399af4cc071eb3cd6acb142db738))
* **capability:** declara el contrato de agent.sessions ([b21efe5](https://github.com/getmilpa/agent/commit/b21efe56560b4708c6fb9fca8352b7af227d5280))
* **composer:** declarar type milpa-capability para que el paquete sea descubrible por lo que es ([d9943cc](https://github.com/getmilpa/agent/commit/d9943cccbfc9eed323a2baa501a8b896df8ec1a3))
* el README lleva el lockup de la familia y la atribucion al pie ([29b5f58](https://github.com/getmilpa/agent/commit/29b5f58f126d57de9e729b8641e1570d3e724792))
* este paquete declara que aporta ([21e97a3](https://github.com/getmilpa/agent/commit/21e97a36f0a39ffc2c543a8bf5c0d79697c5e6db))
* gate outbound third-party and durable public mutations in all autonomy modes ([#140](https://github.com/getmilpa/agent/issues/140)) ([dfe8fef](https://github.com/getmilpa/agent/commit/dfe8fef043f27d3c07dd804fdb95c764a75b97f1))
* **manifest:** the capability names a command that runs ([#107](https://github.com/getmilpa/agent/issues/107)) ([5751a4c](https://github.com/getmilpa/agent/commit/5751a4ca19670707f0dcf1434028c0b4b579cc0c))
* preserve Anthropic content_blocks verbatim in ModelCallIntake ([#144](https://github.com/getmilpa/agent/issues/144)) ([b628501](https://github.com/getmilpa/agent/commit/b628501a3e21d663451b4fa37b905283eca30653))
* preserve emitted debt signals in work snapshots ([c7fb358](https://github.com/getmilpa/agent/commit/c7fb358e8fd1774587c48ac96e455dee950c110a))
* preserve emitted debt signals in work snapshots ([eb6cb56](https://github.com/getmilpa/agent/commit/eb6cb56f2d3c5112574f1875de4f1b4d12651250))
* preserve open trial workspaces across session compaction ([#146](https://github.com/getmilpa/agent/issues/146)) ([db01d43](https://github.com/getmilpa/agent/commit/db01d439e06723bb1e44fef097a34b36eaa4e0e2))
* **projector:** a parked question travels whole, with the options the agent proposed ([#91](https://github.com/getmilpa/agent/issues/91)) ([5e6636d](https://github.com/getmilpa/agent/commit/5e6636dcfd65768077905f7aa4b352a4dc8c07ea))
* **projector:** a turn carries its content, and an answer says which question it settled ([#93](https://github.com/getmilpa/agent/issues/93)) ([02955cb](https://github.com/getmilpa/agent/commit/02955cbd1e5f07d54957a8f7ff76b2837bfcb8fa))
* **projector:** a work cycle is any turn, not only an assistant one — real agent runs record user turn, then work, then response ([#51](https://github.com/getmilpa/agent/issues/51)) ([ffffe85](https://github.com/getmilpa/agent/commit/ffffe85c5c4b4de19e04c0697c384d5d92a6d1dc))
* provide multibyte functions for standalone prerequisite checks ([#142](https://github.com/getmilpa/agent/issues/142)) ([0849c0f](https://github.com/getmilpa/agent/commit/0849c0f6d23d9f64bad9177377a21942c61cbc9c))
* retain observed tool-call provenance in model intake ([4ff485d](https://github.com/getmilpa/agent/commit/4ff485dcb304b614ffca315e5293d31356c4ba0d))
* retain observed tool-call provenance in model intake ([777fee8](https://github.com/getmilpa/agent/commit/777fee8f26b441a07ae8580b3deb935078999fa6))
* **session:** an answer to a consent question says that nothing has run yet ([#111](https://github.com/getmilpa/agent/issues/111)) ([7705d43](https://github.com/getmilpa/agent/commit/7705d43ada0c9d58d22012531f759ef89c895738))
* the capability contract speaks English ([02acad5](https://github.com/getmilpa/agent/commit/02acad55723aa63a7343cc09e74be3aacce39134))
* the example of a terminal principal names nobody (greenhouse evidence/1192) ([#128](https://github.com/getmilpa/agent/issues/128)) ([83f0ea1](https://github.com/getmilpa/agent/commit/83f0ea1a2893bfd2df7eff15247e263e4295510c))
* the house speaks English to its resident, and every run end rings the hub ([#115](https://github.com/getmilpa/agent/issues/115)) ([ed3a200](https://github.com/getmilpa/agent/commit/ed3a200df185df5a9f4e20bf58d74a51694f1bc1))
* wait for relevant release checks ([#31](https://github.com/getmilpa/agent/issues/31)) ([525f651](https://github.com/getmilpa/agent/commit/525f651b86d4d5c139f6b87aa2b3f84406286158))
* what Composer installs carries no tests, nor a machine's name with them ([#125](https://github.com/getmilpa/agent/issues/125)) ([3686263](https://github.com/getmilpa/agent/commit/3686263206ad943aeee375028cdbec574a082b12))
* window-aware compaction (compact by token budget, not only turns) ([#60](https://github.com/getmilpa/agent/issues/60)) ([bf017b5](https://github.com/getmilpa/agent/commit/bf017b5fe4a7df4b8218da77eeeee3745a0a7180))


### Miscellaneous Chores

* primer release como v0.1.0 ([3e9c256](https://github.com/getmilpa/agent/commit/3e9c2566f090b9b7b66baa65ab413cddf663d306))

## [0.55.0](https://github.com/getmilpa/agent/compare/v0.54.0...v0.55.0) (2026-12-19)

### Features

* Open original, versioned or mixed session ledgers with `SessionFile::open()`. The model messages and the logical window are decoded independently before session facts are computed.
* Require `milpa/event-store` 0.6 or later on the 0.x line. New rows keep the original format by default. The optional `writeV2` argument is for use after every reader of the ledger supports versioned records.

## [0.54.0](https://github.com/getmilpa/agent/compare/v0.53.8...v0.54.0) (2026-12-18)

### Features

* Open a session ledger through `SessionFile::open()` to share repeated message and window entries within each session on supported file readers.
* Omit model call payloads when reducing session state on stores with projected replay. Observations, raw streams, event order and timestamps stay intact. Stores implementing the original interface continue to use full replay.

## [0.53.8](https://github.com/getmilpa/agent/compare/v0.53.7...v0.53.8) (2026-12-18)

### Bug Fixes

* Preserve open trial workspaces in compacted session summaries so the next turn can resume or promote existing work. The optional `openTrials` field records the latest operation and a bounded list of observed paths per workspace. Sessions without open trials keep the same JSON.

## [0.53.7](https://github.com/getmilpa/agent/compare/v0.53.6...v0.53.7) (2026-12-18)

### Bug Fixes

* Preserve structured provider `content` arrays (such as Anthropic `tool_use` and `tool_result` blocks) verbatim under `content_blocks` in `ModelCallIntake` without altering string messages or fabricating roles.

## [0.53.6](https://github.com/getmilpa/agent/compare/v0.53.5...v0.53.6) (2026-12-18)

### Bug Fixes

* Require `symfony/polyfill-mbstring` in production so prerequisite checks count UTF-8 characters correctly when the native extension is absent.

## [0.53.5](https://github.com/getmilpa/agent/compare/v0.53.4...v0.53.5) (2026-12-16)


### Bug Fixes

* gate outbound third-party and durable public mutations in all autonomy modes ([#140](https://github.com/getmilpa/agent/issues/140)) ([dfe8fef](https://github.com/getmilpa/agent/commit/dfe8fef043f27d3c07dd804fdb95c764a75b97f1))

## [0.53.4](https://github.com/getmilpa/agent/compare/v0.53.3...v0.53.4) (2026-11-20)


### Bug Fixes

* retain observed tool-call provenance in model intake ([4ff485d](https://github.com/getmilpa/agent/commit/4ff485dcb304b614ffca315e5293d31356c4ba0d))
* retain observed tool-call provenance in model intake ([777fee8](https://github.com/getmilpa/agent/commit/777fee8f26b441a07ae8580b3deb935078999fa6))

## [0.53.3](https://github.com/getmilpa/agent/compare/v0.53.2...v0.53.3) (2026-11-19)


### Bug Fixes

* preserve emitted debt signals in work snapshots ([c7fb358](https://github.com/getmilpa/agent/commit/c7fb358e8fd1774587c48ac96e455dee950c110a))
* preserve emitted debt signals in work snapshots ([eb6cb56](https://github.com/getmilpa/agent/commit/eb6cb56f2d3c5112574f1875de4f1b4d12651250))

## [0.53.2](https://github.com/getmilpa/agent/compare/v0.53.1...v0.53.2) (2026-10-11)


### Bug Fixes

* the example of a terminal principal names nobody (greenhouse evidence/1192) ([#128](https://github.com/getmilpa/agent/issues/128)) ([83f0ea1](https://github.com/getmilpa/agent/commit/83f0ea1a2893bfd2df7eff15247e263e4295510c))

## [0.53.1](https://github.com/getmilpa/agent/compare/v0.53.0...v0.53.1) (2026-10-08)


### Bug Fixes

* what Composer installs carries no tests, nor a machine's name with them ([#125](https://github.com/getmilpa/agent/issues/125)) ([3686263](https://github.com/getmilpa/agent/commit/3686263206ad943aeee375028cdbec574a082b12))

## [0.53.0](https://github.com/getmilpa/agent/compare/v0.52.0...v0.53.0) (2026-10-07)


### Features

* the execution receipt can say where the operation ran and what state it left ([#121](https://github.com/getmilpa/agent/issues/121)) ([1631fa6](https://github.com/getmilpa/agent/commit/1631fa6db0a9096fb0b14a86013a7d368798e460))

## [0.52.0](https://github.com/getmilpa/agent/compare/v0.51.1...v0.52.0) (2026-09-29)


### Features

* **session:** read who opened a session without reading the session ([#117](https://github.com/getmilpa/agent/issues/117)) ([43673b1](https://github.com/getmilpa/agent/commit/43673b148f7f959ab0487826798f5885bc666857))


### Bug Fixes

* a permission question offers yes/no, the language it is asked in ([#118](https://github.com/getmilpa/agent/issues/118)) ([6d506bf](https://github.com/getmilpa/agent/commit/6d506bf29939399af4cc071eb3cd6acb142db738))

## [0.51.1](https://github.com/getmilpa/agent/compare/v0.51.0...v0.51.1) (2026-09-29)


### Bug Fixes

* the house speaks English to its resident, and every run end rings the hub ([#115](https://github.com/getmilpa/agent/issues/115)) ([ed3a200](https://github.com/getmilpa/agent/commit/ed3a200df185df5a9f4e20bf58d74a51694f1bc1))

## [0.51.0](https://github.com/getmilpa/agent/compare/v0.50.1...v0.51.0) (2026-09-28)


### Features

* **session:** the session keeps the receipt of the signature that opened its sequence ([#113](https://github.com/getmilpa/agent/issues/113)) ([57e0500](https://github.com/getmilpa/agent/commit/57e0500b82e8a3c8f8f039628193a71be8aa1a98))

## [0.50.1](https://github.com/getmilpa/agent/compare/v0.50.0...v0.50.1) (2026-09-24)


### Bug Fixes

* **session:** an answer to a consent question says that nothing has run yet ([#111](https://github.com/getmilpa/agent/issues/111)) ([7705d43](https://github.com/getmilpa/agent/commit/7705d43ada0c9d58d22012531f759ef89c895738))

## [0.50.0](https://github.com/getmilpa/agent/compare/v0.49.1...v0.50.0) (2026-09-24)


### Features

* **session:** a run's end is a typed fact, and an answer carries its object ([#109](https://github.com/getmilpa/agent/issues/109)) ([068d91b](https://github.com/getmilpa/agent/commit/068d91b4dde4830d81c3b11b0117a31c1da0f48f))

## [0.49.1](https://github.com/getmilpa/agent/compare/v0.49.0...v0.49.1) (2026-09-23)


### Bug Fixes

* **manifest:** the capability names a command that runs ([#107](https://github.com/getmilpa/agent/issues/107)) ([5751a4c](https://github.com/getmilpa/agent/commit/5751a4ca19670707f0dcf1434028c0b4b579cc0c))

## [0.49.0](https://github.com/getmilpa/agent/compare/v0.48.0...v0.49.0) (2026-09-21)


### Features

* preserve resident history and prerequisite outcomes ([749488e](https://github.com/getmilpa/agent/commit/749488e40efa5682462352eb08cff47549be7a2a))

## [0.48.0](https://github.com/getmilpa/agent/compare/v0.47.0...v0.48.0) (2026-09-20)


### Features

* distinguish recorded results from producer reinvocation ([9771653](https://github.com/getmilpa/agent/commit/9771653522d43410700cd7c163d72f9f25f34bfe))

## [0.47.0](https://github.com/getmilpa/agent/compare/v0.46.0...v0.47.0) (2026-09-17)


### Features

* retain observed provider output limits in model intake ([a1a2809](https://github.com/getmilpa/agent/commit/a1a2809966a8438394066a32c771b90eb2d11092))

## [0.46.0](https://github.com/getmilpa/agent/compare/v0.45.0...v0.46.0) (2026-09-17)


### Features

* distinguish diagnostic novelty from positive verification ([24e2f34](https://github.com/getmilpa/agent/commit/24e2f346c9b8b5e4b3b9dc45872449067c93c83a))

## [0.45.0](https://github.com/getmilpa/agent/compare/v0.44.0...v0.45.0) (2026-09-17)


### Features

* retain explicit model response format in native intake (greenhouse 0421) ([e777570](https://github.com/getmilpa/agent/commit/e7775708b7b6c8a8b0ecdacc7de9e8f961921c3d))

## [0.44.0](https://github.com/getmilpa/agent/compare/v0.43.2...v0.44.0) (2026-09-13)


### Features

* record observed effects for session progress ([709c58a](https://github.com/getmilpa/agent/commit/709c58afde5a3682f4c004f4907d899996322697))
* record observed effects for session progress (0346/0663) ([b12278d](https://github.com/getmilpa/agent/commit/b12278d21ff93f12714c7155529cdc71ca9fb34a))

## [0.43.2](https://github.com/getmilpa/agent/compare/v0.43.1...v0.43.2) (2026-09-09)


### Bug Fixes

* **projector:** a turn carries its content, and an answer says which question it settled ([#93](https://github.com/getmilpa/agent/issues/93)) ([02955cb](https://github.com/getmilpa/agent/commit/02955cbd1e5f07d54957a8f7ff76b2837bfcb8fa))

## [0.43.1](https://github.com/getmilpa/agent/compare/v0.43.0...v0.43.1) (2026-09-09)


### Bug Fixes

* **projector:** a parked question travels whole, with the options the agent proposed ([#91](https://github.com/getmilpa/agent/issues/91)) ([5e6636d](https://github.com/getmilpa/agent/commit/5e6636dcfd65768077905f7aa4b352a4dc8c07ea))

## [0.43.0](https://github.com/getmilpa/agent/compare/v0.42.0...v0.43.0) (2026-09-08)


### Features

* **session:** the opening event records who started the session ([#89](https://github.com/getmilpa/agent/issues/89)) ([664b9f1](https://github.com/getmilpa/agent/commit/664b9f192074ba08cdd6c1922f27e5638717ea88))

## [0.42.0](https://github.com/getmilpa/agent/compare/v0.41.0...v0.42.0) (2026-09-07)


### Features

* a compensation cites its call instead of copying its arguments ([#87](https://github.com/getmilpa/agent/issues/87)) ([ec3bd9a](https://github.com/getmilpa/agent/commit/ec3bd9a7d4620f341c4e864109dde131215de3fd))

## [0.41.0](https://github.com/getmilpa/agent/compare/v0.40.0...v0.41.0) (2026-09-04)


### Features

* the session goal can change mid-session — session.goal_changed, SessionStore::setGoal (greenhouse decisions/0202) ([#85](https://github.com/getmilpa/agent/issues/85)) ([e891a93](https://github.com/getmilpa/agent/commit/e891a9381e23247e91a4000f642368a1e45d289a))

## [0.40.0](https://github.com/getmilpa/agent/compare/v0.39.0...v0.40.0) (2026-09-02)


### Features

* WorkSnapshot — where the work stands, derived from the session stream ([#83](https://github.com/getmilpa/agent/issues/83)) ([004b66d](https://github.com/getmilpa/agent/commit/004b66dd3d2222743ae8dc9f31efe2e4a69e2ca7))

## [0.39.0](https://github.com/getmilpa/agent/compare/v0.38.0...v0.39.0) (2026-09-02)


### Features

* an evidence receipt declares its scope and freshness is derived ([#81](https://github.com/getmilpa/agent/issues/81)) ([b4d3e8b](https://github.com/getmilpa/agent/commit/b4d3e8b2846ef140f0d0ec7513a68be0c8d10ea0))

## [0.38.0](https://github.com/getmilpa/agent/compare/v0.37.0...v0.38.0) (2026-09-02)


### Features

* evidence reads a predicate, not only a producer ([#79](https://github.com/getmilpa/agent/issues/79)) ([a3fa939](https://github.com/getmilpa/agent/commit/a3fa939916ed77f7272905f0aa5bc2ce25e8ef81))

## [0.37.0](https://github.com/getmilpa/agent/compare/v0.36.0...v0.37.0) (2026-09-02)


### Features

* ProgressReceipt — semantic progress per call, derived from the stream (greenhouse decisions/0185) ([#77](https://github.com/getmilpa/agent/issues/77)) ([d40439a](https://github.com/getmilpa/agent/commit/d40439a3f3f946dbfbe44f51d6fc5617c41fd320))

## [0.36.0](https://github.com/getmilpa/agent/compare/v0.35.0...v0.36.0) (2026-09-01)


### ⚠ BREAKING CHANGES

* the raw door to done closes — completeTodo is the only path (greenhouse decisions/0183) ([#75](https://github.com/getmilpa/agent/issues/75))

### Features

* the raw door to done closes — completeTodo is the only path (greenhouse decisions/0183) ([#75](https://github.com/getmilpa/agent/issues/75)) ([1614e2d](https://github.com/getmilpa/agent/commit/1614e2d813ac77b440739fa1e4922e79bff3eb1a))

## [0.35.0](https://github.com/getmilpa/agent/compare/v0.34.0...v0.35.0) (2026-09-01)


### Features

* whole-window budget for composition and compaction ([#73](https://github.com/getmilpa/agent/issues/73)) ([7f7635b](https://github.com/getmilpa/agent/commit/7f7635be8f6b35573c798a2c9a46cd5a0789cbf1))

## [0.34.0](https://github.com/getmilpa/agent/compare/v0.33.0...v0.34.0) (2026-09-01)


### Features

* evidence-backed work state and truncation honesty in session facts ([#71](https://github.com/getmilpa/agent/issues/71)) ([3cc0991](https://github.com/getmilpa/agent/commit/3cc099118c2b0ca88ae965d78ccc5c5c7125187e))

## [0.33.0](https://github.com/getmilpa/agent/compare/v0.32.0...v0.33.0) (2026-09-01)


### Features

* preserve operational facts across compaction ([#69](https://github.com/getmilpa/agent/issues/69)) ([56654d3](https://github.com/getmilpa/agent/commit/56654d3193f4b0e7523d7a57ff02e76d82de312a))

## [0.32.0](https://github.com/getmilpa/agent/compare/v0.31.0...v0.32.0) (2026-09-01)


### Features

* narrow session-fact queries for cheap recovery ([#67](https://github.com/getmilpa/agent/issues/67)) ([d1e4d58](https://github.com/getmilpa/agent/commit/d1e4d580f1f6c49c68adffb604fde5335cce77c8))
* per-session evidence ledger grounding a todo's done ([#66](https://github.com/getmilpa/agent/issues/66)) ([a548a78](https://github.com/getmilpa/agent/commit/a548a78f539e7be6614836c81c4cf8f5a7261440))

## [0.31.0](https://github.com/getmilpa/agent/compare/v0.30.0...v0.31.0) (2026-08-30)


### Features

* a declared confirmation is a session confirmation, not a per-call signature ([#64](https://github.com/getmilpa/agent/issues/64)) ([f716853](https://github.com/getmilpa/agent/commit/f7168533ad47c18cb18336952ff5acc91e93518b))

## [0.30.0](https://github.com/getmilpa/agent/compare/v0.29.1...v0.30.0) (2026-08-30)


### Features

* record what a model call reasoned as its own session event ([#62](https://github.com/getmilpa/agent/issues/62)) ([0a4634c](https://github.com/getmilpa/agent/commit/0a4634c2b3c44c25487d12e16bd229a233e8d0f3))

## [0.29.1](https://github.com/getmilpa/agent/compare/v0.29.0...v0.29.1) (2026-08-30)


### Bug Fixes

* window-aware compaction (compact by token budget, not only turns) ([#60](https://github.com/getmilpa/agent/issues/60)) ([bf017b5](https://github.com/getmilpa/agent/commit/bf017b5fe4a7df4b8218da77eeeee3745a0a7180))

## [0.29.0](https://github.com/getmilpa/agent/compare/v0.28.0...v0.29.0) (2026-08-30)


### Features

* the session gate governs egress, not mutation alone ([0f30861](https://github.com/getmilpa/agent/commit/0f30861293215216c29ebb08d29511378157eb5a))
* the session gate governs egress, not mutation alone ([2d08288](https://github.com/getmilpa/agent/commit/2d082881057d92ba069ff49ab995e070f733b04c))

## [0.28.0](https://github.com/getmilpa/agent/compare/v0.27.0...v0.28.0) (2026-08-28)


### Features

* record what a model call cost as its own session.model_returned event ([#55](https://github.com/getmilpa/agent/issues/55)) ([08d66d6](https://github.com/getmilpa/agent/commit/08d66d6441789d7b50907f2a6e0a5a1a67dda06d))

## [0.27.0](https://github.com/getmilpa/agent/compare/v0.26.1...v0.27.0) (2026-08-25)


### Features

* a paused governed sequence is a first-class session fact ([#53](https://github.com/getmilpa/agent/issues/53)) ([66fa84c](https://github.com/getmilpa/agent/commit/66fa84c2ea3bf8d4d9c2677bb379a912a8bf9427))

## [0.26.1](https://github.com/getmilpa/agent/compare/v0.26.0...v0.26.1) (2026-08-24)


### Bug Fixes

* **projector:** a work cycle is any turn, not only an assistant one — real agent runs record user turn, then work, then response ([#51](https://github.com/getmilpa/agent/issues/51)) ([ffffe85](https://github.com/getmilpa/agent/commit/ffffe85c5c4b4de19e04c0697c384d5d92a6d1dc))

## [0.26.0](https://github.com/getmilpa/agent/compare/v0.25.0...v0.26.0) (2026-08-24)


### Features

* **store:** SessionStore::stream exposes raw events for the board's per-turn fold; retire the per-event operation card ([#49](https://github.com/getmilpa/agent/issues/49)) ([9b20f98](https://github.com/getmilpa/agent/commit/9b20f98a300ba80e9ff3f82491f4165ee6d3bdbc))

## [0.25.0](https://github.com/getmilpa/agent/compare/v0.24.0...v0.25.0) (2026-08-24)


### Features

* **projector:** the board's unit of work is the assistant turn — boardCards folds the stream into one card per turn ([#47](https://github.com/getmilpa/agent/issues/47)) ([1a1a1d9](https://github.com/getmilpa/agent/commit/1a1a1d98f7b842fe454aab6f93ff97176a67ade3))

## [0.24.0](https://github.com/getmilpa/agent/compare/v0.23.0...v0.24.0) (2026-08-24)


### Features

* **projector:** the executed operation is itself a board card — the board stops costing the agent attention ([#45](https://github.com/getmilpa/agent/issues/45)) ([04b38a7](https://github.com/getmilpa/agent/commit/04b38a7f97e8409937e6e65f69369e9657243eba))

## [0.23.0](https://github.com/getmilpa/agent/compare/v0.22.0...v0.23.0) (2026-08-21)


### Features

* a trial runs without consent when its composed profile fits the trial ceiling AND is confined ([#43](https://github.com/getmilpa/agent/issues/43)) ([afcfaa1](https://github.com/getmilpa/agent/commit/afcfaa16e151045c098ef29c8c4f60328dffe7c3))

## [0.22.0](https://github.com/getmilpa/agent/compare/v0.21.0...v0.22.0) (2026-08-21)


### ⚠ BREAKING CHANGES

* milpa/agent now depends on milpa/command (>=0.17) so the comparison happens in one place; Session gains a named ctor parameter.

### Features

* a grant carries an envelope; allows() and decide() judge the composed call against it ([72cbc88](https://github.com/getmilpa/agent/commit/72cbc888d3e4259cc098c1afd69ae06771973af9))

## [0.21.0](https://github.com/getmilpa/agent/compare/v0.20.0...v0.21.0) (2026-08-19)


### Features

* SessionStore::loadAll() reconstructs every session in one log read ([cc29f28](https://github.com/getmilpa/agent/commit/cc29f28be1e2ca40c3bcb85f30731b0024a475d9))
* SessionStore::loadAll() reconstructs every session in one log read ([989edd1](https://github.com/getmilpa/agent/commit/989edd1493cedbb15394523aad6fcb9fb89cbba4))

## [0.20.0](https://github.com/getmilpa/agent/compare/v0.19.0...v0.20.0) (2026-08-19)


### Features

* a composition that lowers a ceiling is recorded as a fact ([#37](https://github.com/getmilpa/agent/issues/37)) ([4e5af0d](https://github.com/getmilpa/agent/commit/4e5af0d68d9a3eca009bf255286c108eb1ddee45))

## [0.19.0](https://github.com/getmilpa/agent/compare/v0.18.0...v0.19.0) (2026-08-18)


### Features

* a session stores the signed assertion that names its owner ([#35](https://github.com/getmilpa/agent/issues/35)) ([5239361](https://github.com/getmilpa/agent/commit/52393614629950d32780ea786a638c3a86e9a496))

## [0.18.0](https://github.com/getmilpa/agent/compare/v0.17.1...v0.18.0) (2026-08-18)


### Features

* declare each session window message class ([#33](https://github.com/getmilpa/agent/issues/33)) ([dfef1c8](https://github.com/getmilpa/agent/commit/dfef1c898ed7522841c43bc0da0e9c030b0f7154))

## [0.17.1](https://github.com/getmilpa/agent/compare/v0.17.0...v0.17.1) (2026-08-17)


### Bug Fixes

* wait for relevant release checks ([#31](https://github.com/getmilpa/agent/issues/31)) ([525f651](https://github.com/getmilpa/agent/commit/525f651b86d4d5c139f6b87aa2b3f84406286158))

## [0.17.0](https://github.com/getmilpa/agent/compare/v0.16.0...v0.17.0) (2026-08-17)


### Features

* the system prompt becomes a fact appended when it changes ([#28](https://github.com/getmilpa/agent/issues/28)) ([6361d87](https://github.com/getmilpa/agent/commit/6361d878acebe215ecd6f4a475643986496a7736))

## [0.16.0](https://github.com/getmilpa/agent/compare/v0.15.0...v0.16.0) (2026-08-17)


### Features

* an event that declares the effect happened, and keeps two identities apart ([#25](https://github.com/getmilpa/agent/issues/25)) ([daed434](https://github.com/getmilpa/agent/commit/daed4347af0c95b29d1caff61d0b756b77969807))

## [0.8.0](https://github.com/getmilpa/agent/compare/v0.7.0...v0.8.0) (2026-08-07)


### Features

* an empty --first lifts the standing obligation — and the lift ends the discipline ([a45c5cc](https://github.com/getmilpa/agent/commit/a45c5ccfd4a14b894aab17e0b1f1ccef6f2f0fcf))

## [0.7.0](https://github.com/getmilpa/agent/compare/v0.6.0...v0.7.0) (2026-08-06)


### Features

* cards carry lineage and answering projects — the board's source becomes fully legible ([6ff38bd](https://github.com/getmilpa/agent/commit/6ff38bdebb15e297da275385d71dd1230da37b24))

## [0.6.0](https://github.com/getmilpa/agent/compare/v0.5.2...v0.6.0) (2026-08-05)


### Features

* **channel:** un mensaje entre sesiones del mismo árbol, como evento del stream ([44275db](https://github.com/getmilpa/agent/commit/44275db6e2feb469ac2ac6acb9c3789960df4eb7))

## [0.5.2](https://github.com/getmilpa/agent/compare/v0.5.1...v0.5.2) (2026-08-04)


### Bug Fixes

* **capability:** declara el contrato de agent.sessions ([b21efe5](https://github.com/getmilpa/agent/commit/b21efe56560b4708c6fb9fca8352b7af227d5280))

## [0.5.1](https://github.com/getmilpa/agent/compare/v0.5.0...v0.5.1) (2026-08-04)


### Bug Fixes

* **composer:** declarar type milpa-capability para que el paquete sea descubrible por lo que es ([d9943cc](https://github.com/getmilpa/agent/commit/d9943cccbfc9eed323a2baa501a8b896df8ec1a3))

## [0.5.0](https://github.com/getmilpa/agent/compare/v0.4.0...v0.5.0) (2026-08-03)


### Features

* la proyección de una herramienta llamada lleva su resultado ([f9d04e7](https://github.com/getmilpa/agent/commit/f9d04e70e72c7b0878cf0183c5dd173d89bf1789))

## [0.4.0](https://github.com/getmilpa/agent/compare/v0.3.0...v0.4.0) (2026-08-02)


### Features

* questions carry a reason code, and decisions inherit reason and why ([0c3c7b5](https://github.com/getmilpa/agent/commit/0c3c7b51eb6cd7916642469ef6a81b68b2873d47))

## [0.3.0](https://github.com/getmilpa/agent/compare/v0.2.2...v0.3.0) (2026-08-02)


### Features

* activity is a projection, not a gap ([27f64a8](https://github.com/getmilpa/agent/commit/27f64a8ab932e40ae41eaa577416e9275d4c4e6e))

## [0.2.2](https://github.com/getmilpa/agent/compare/v0.2.1...v0.2.2) (2026-08-01)


### Bug Fixes

* the capability contract speaks English ([02acad5](https://github.com/getmilpa/agent/commit/02acad55723aa63a7343cc09e74be3aacce39134))

## [0.2.1](https://github.com/getmilpa/agent/compare/v0.2.0...v0.2.1) (2026-08-01)


### Bug Fixes

* este paquete declara que aporta ([21e97a3](https://github.com/getmilpa/agent/commit/21e97a36f0a39ffc2c543a8bf5c0d79697c5e6db))

## [0.2.0](https://github.com/getmilpa/agent/compare/v0.1.0...v0.2.0) (2026-08-01)


### Features

* la sesion registra linaje, origen y que paso con lo que quedo abierto ([0e581cc](https://github.com/getmilpa/agent/commit/0e581cca770b95442b1376c50ec453cafa1a2d6f))

## 0.1.0 (2026-08-01)


### Features

* milpa/agent — sesiones largas como stream de eventos ([a8cfb43](https://github.com/getmilpa/agent/commit/a8cfb4352f26cb570513c52cea4ab2416c4d4ee8))


### Bug Fixes

* el README lleva el lockup de la familia y la atribucion al pie ([29b5f58](https://github.com/getmilpa/agent/commit/29b5f58f126d57de9e729b8641e1570d3e724792))


### Miscellaneous Chores

* primer release como v0.1.0 ([3e9c256](https://github.com/getmilpa/agent/commit/3e9c2566f090b9b7b66baa65ab413cddf663d306))
