# Changelog

Metricove follows Semantic Versioning. Before 1.0.0, releases use `0.MINOR.PATCH`: features and breaking changes increment MINOR; compatible fixes increment PATCH. Release Please opens reviewable release pull requests from Conventional Commit titles and commit subjects, including the dated changelog section and version updates. The first stable release will use `1.0.0` once the public API and installation behavior are considered stable. See [the release guide](docs/releases.md) for release and image procedures.

## Unreleased

### Removed

* **import:** remove the Notion food import (the Notion section on `/modules/import`, `POST /api/import/notion/food/preview`, `POST /api/import/notion/food/import`, the `preview_import_notion_recipes` MCP tool and the `import:create` MCP token scope). Recipes and meal plans that were already imported from Notion are kept unchanged, including their `source_system`/`source_id` references and review flags, and stay editable in Recipes and Meal Planning. CSV, CAMT.053 and meter photo imports are unaffected.

## [0.58.2](https://github.com/marcel-breuer/metricove/compare/metricove-v0.58.1...metricove-v0.58.2) (2027-01-01)


### Bug Fixes

* **web:** make dialogs operable with the keyboard ([a8cb60b](https://github.com/marcel-breuer/metricove/commit/a8cb60bf030b15148139fb324bf06976193360c6))
* **web:** make dialogs operable with the keyboard ([832c9a2](https://github.com/marcel-breuer/metricove/commit/832c9a22278b0417bd3f6b4e565a964b0c6606b3)), refs [#649](https://github.com/marcel-breuer/metricove/issues/649)

## [0.58.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.58.0...metricove-v0.58.1) (2027-01-01)


### Bug Fixes

* **recipes:** simplify the ingredient list in the recipe form ([42e33d5](https://github.com/marcel-breuer/metricove/commit/42e33d51eca6134ab57d575015a4797d7a3817cc))
* **recipes:** simplify the ingredient list in the recipe form ([9eb30ee](https://github.com/marcel-breuer/metricove/commit/9eb30ee8dca82792490a5d195ed70210f2593d3b)), refs [#647](https://github.com/marcel-breuer/metricove/issues/647)

## [0.58.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.57.0...metricove-v0.58.0) (2027-01-01)


### Features

* **recipes:** redesign the recipe create and edit form ([9a16d9e](https://github.com/marcel-breuer/metricove/commit/9a16d9e34e5e1e03290a38ea2a2994f16d681918))
* **recipes:** redesign the recipe create and edit form ([b4a7086](https://github.com/marcel-breuer/metricove/commit/b4a708666e26a6ed2a923d68837bea25bf36e417)), refs [#642](https://github.com/marcel-breuer/metricove/issues/642)
* share new notes, receipts and copied meal weeks with the household by default ([950c2d4](https://github.com/marcel-breuer/metricove/commit/950c2d4c5ecf46de39dd8ece21d22817f9c3fd25))
* share new notes, receipts and copied meal weeks with the household by default ([c706a99](https://github.com/marcel-breuer/metricove/commit/c706a99811f92f636b189bed404edb9b258697e2)), refs [#643](https://github.com/marcel-breuer/metricove/issues/643)


### Bug Fixes

* **web:** drop private wording from receipt delete prompt ([6f4a944](https://github.com/marcel-breuer/metricove/commit/6f4a9449fee97e5c526f00d2b2a69b3bd73e919f))

## [0.57.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.56.0...metricove-v0.57.0) (2027-01-01)


### Features

* **web:** searchable recipe picker and household visibility by default ([2abd85c](https://github.com/marcel-breuer/metricove/commit/2abd85c82f6d8fb35c55ff9e0849c44728143a07))
* **web:** searchable recipe picker and household visibility by default ([63b96a5](https://github.com/marcel-breuer/metricove/commit/63b96a5b9a001dac4f419a70ac3e0b4a6380b6e7)), refs [#639](https://github.com/marcel-breuer/metricove/issues/639)

## [0.56.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.55.0...metricove-v0.56.0) (2026-12-31)


### Features

* **utilities:** add calendar month consumption and forecast ([2cae4ed](https://github.com/marcel-breuer/metricove/commit/2cae4ed31559ca18bd1368cc68459584c97fedcd))
* **utilities:** show monthly consumption and forecast ([c5369d2](https://github.com/marcel-breuer/metricove/commit/c5369d28bf8eee65e5a9f275e08bc7202d93dd58))
* **web:** show monthly utility consumption forecast ([3ea1b35](https://github.com/marcel-breuer/metricove/commit/3ea1b35fb93110e8627c737b468e3f07222fa6d6))


### Bug Fixes

* **web:** compare only fully covered months ([dcf2580](https://github.com/marcel-breuer/metricove/commit/dcf2580c3122d7e32144734e0979eecbc00982f0))
* **web:** explain why monthly consumption is missing ([bf3b6cc](https://github.com/marcel-breuer/metricove/commit/bf3b6cc4591c5133973b19235361c218bcf22865))

## [0.55.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.54.4...metricove-v0.55.0) (2026-12-31)


### Features

* **web:** delete utility meter readings ([4b8b690](https://github.com/marcel-breuer/metricove/commit/4b8b6900b12aa71c22a98bafed2c35a187438a67))
* **web:** delete utility meter readings ([b6e1a28](https://github.com/marcel-breuer/metricove/commit/b6e1a28fda1f06be9e822c55a5d4f7f321c9b466)), refs [#632](https://github.com/marcel-breuer/metricove/issues/632)

## [0.54.4](https://github.com/marcel-breuer/metricove/compare/metricove-v0.54.3...metricove-v0.54.4) (2026-12-31)


### Bug Fixes

* **web:** save utility meter readings again ([5d6f8e5](https://github.com/marcel-breuer/metricove/commit/5d6f8e560dbeba3d18d3916f8042e237dee7bba0))
* **web:** save utility meter readings again ([13b55ab](https://github.com/marcel-breuer/metricove/commit/13b55abf8aa142b82474f9fad78b8555f0df9354)), refs [#629](https://github.com/marcel-breuer/metricove/issues/629)

## [0.54.3](https://github.com/marcel-breuer/metricove/compare/metricove-v0.54.2...metricove-v0.54.3) (2026-12-28)


### Documentation

* add product screenshots to the README ([#625](https://github.com/marcel-breuer/metricove/issues/625)) ([0e77e55](https://github.com/marcel-breuer/metricove/commit/0e77e559aa2cb8f6d0bdaffa3214e0ca6bac346d))

## [0.54.2](https://github.com/marcel-breuer/metricove/compare/metricove-v0.54.1...metricove-v0.54.2) (2026-12-27)


### Documentation

* rewrite the README and translate the CI notes ([#620](https://github.com/marcel-breuer/metricove/issues/620)) ([855890c](https://github.com/marcel-breuer/metricove/commit/855890c9cb7ef5eb45fcfd3cb66271c5796bd206))

## [0.54.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.54.0...metricove-v0.54.1) (2026-12-27)


### Bug Fixes

* **web:** finish the redesign with cleanup and small layout fixes ([#615](https://github.com/marcel-breuer/metricove/issues/615)) ([bbbdac3](https://github.com/marcel-breuer/metricove/commit/bbbdac329846f54498dfce34a52d77278b4d998d)), refs [#594](https://github.com/marcel-breuer/metricove/issues/594)

## [0.54.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.53.0...metricove-v0.54.0) (2026-12-27)


### Features

* **web:** redesign the Today page ([#613](https://github.com/marcel-breuer/metricove/issues/613)) ([0915d9e](https://github.com/marcel-breuer/metricove/commit/0915d9e0ea53791e6601eab1cbf676cc2fe9a42a)), refs [#587](https://github.com/marcel-breuer/metricove/issues/587)

## [0.53.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.52.0...metricove-v0.53.0) (2026-12-27)


### Features

* **web:** redesign vehicle, utility, tracking and receipt lists ([#611](https://github.com/marcel-breuer/metricove/issues/611)) ([aaa1776](https://github.com/marcel-breuer/metricove/commit/aaa1776f04941db7216b086c569f4099122279d8)), refs [#590](https://github.com/marcel-breuer/metricove/issues/590)

## [0.52.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.51.0...metricove-v0.52.0) (2026-12-27)


### Features

* **web:** add shared charts to detail pages and analytics ([#608](https://github.com/marcel-breuer/metricove/issues/608)) ([1dff7a8](https://github.com/marcel-breuer/metricove/commit/1dff7a8283db64cf90c7b5bbd4981caffeaebd9f)), refs [#588](https://github.com/marcel-breuer/metricove/issues/588)

## [0.51.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.50.0...metricove-v0.51.0) (2026-12-27)


### Features

* **web:** redesign tasks, notes, assistant and approvals ([#606](https://github.com/marcel-breuer/metricove/issues/606)) ([4856189](https://github.com/marcel-breuer/metricove/commit/48561890f1de55789284fabcf99b16b89fde60f8)), refs [#591](https://github.com/marcel-breuer/metricove/issues/591)

## [0.50.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.49.0...metricove-v0.50.0) (2026-12-27)


### Features

* **web:** redesign shopping, meal planning, pantry and recipes ([#605](https://github.com/marcel-breuer/metricove/issues/605)) ([e64428d](https://github.com/marcel-breuer/metricove/commit/e64428dbf60150cad252b76f6c84f3b75a1a4c12)), refs [#589](https://github.com/marcel-breuer/metricove/issues/589)

## [0.49.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.48.0...metricove-v0.49.0) (2026-12-27)


### Features

* **web:** redesign profile, settings and administration ([#602](https://github.com/marcel-breuer/metricove/issues/602)) ([952092b](https://github.com/marcel-breuer/metricove/commit/952092bb7778dd21899e0991800443c46b97879f))

## [0.48.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.47.0...metricove-v0.48.0) (2026-12-27)


### Features

* **web:** redesign navigation, header and command palette ([#601](https://github.com/marcel-breuer/metricove/issues/601)) ([0afad05](https://github.com/marcel-breuer/metricove/commit/0afad059046a1683c3fee46862cc1baaadcf8413)), refs [#586](https://github.com/marcel-breuer/metricove/issues/586)

## [0.47.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.46.0...metricove-v0.47.0) (2026-12-27)


### Features

* **web:** redesign sign-in and account entry screens ([#598](https://github.com/marcel-breuer/metricove/issues/598)) ([8e7c492](https://github.com/marcel-breuer/metricove/commit/8e7c492939a105b988878201cdc880656d6413a2)), refs [#593](https://github.com/marcel-breuer/metricove/issues/593)

## [0.46.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.45.0...metricove-v0.46.0) (2026-12-27)


### Features

* **api:** latest readings and trends for lists and Today ([#597](https://github.com/marcel-breuer/metricove/issues/597)) ([7364cc0](https://github.com/marcel-breuer/metricove/commit/7364cc07af7f68539bbc8cb67abbdcb2ea5cead7))

## [0.45.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.44.5...metricove-v0.45.0) (2026-12-27)


### Features

* **web:** neutral surfaces, area colours and refreshed components ([#595](https://github.com/marcel-breuer/metricove/issues/595)) ([74be5c9](https://github.com/marcel-breuer/metricove/commit/74be5c9621a8a637324807818ce074f522e7f12f))

## [0.44.5](https://github.com/marcel-breuer/metricove/compare/metricove-v0.44.4...metricove-v0.44.5) (2026-12-25)


### Bug Fixes

* **search:** search recipes by title so global search stops failing ([#580](https://github.com/marcel-breuer/metricove/issues/580)) ([3f897fa](https://github.com/marcel-breuer/metricove/commit/3f897fa9b600e2d4ef520a452455a2caf077ed63))


### Performance

* **api:** check notification visibility in a fixed number of queries ([#578](https://github.com/marcel-breuer/metricove/issues/578)) ([662b97b](https://github.com/marcel-breuer/metricove/commit/662b97b013e8bbb96c0a2714db4872801d31875b))
* **api:** resolve row permissions once per list for recipes and pantry ([#582](https://github.com/marcel-breuer/metricove/issues/582)) ([c3b4c11](https://github.com/marcel-breuer/metricove/commit/c3b4c11f3308ca9da7cbffef77feb9bf2e2dd10b))

## [0.44.4](https://github.com/marcel-breuer/metricove/compare/metricove-v0.44.3...metricove-v0.44.4) (2026-12-25)


### Bug Fixes

* keep due tasks on Today for large accounts and round report percentage changes ([#572](https://github.com/marcel-breuer/metricove/issues/572)) ([d13fb9b](https://github.com/marcel-breuer/metricove/commit/d13fb9bcc86237847ea15ccab948954a0003b8f2))


### Performance

* **api:** cache config, routes and views at container start ([#564](https://github.com/marcel-breuer/metricove/issues/564)) ([c39b7b2](https://github.com/marcel-breuer/metricove/commit/c39b7b2517c053c7229dd22d45ee426f7b01f264))
* **api:** enable OPcache in PHP-FPM ([#562](https://github.com/marcel-breuer/metricove/issues/562)) ([809801f](https://github.com/marcel-breuer/metricove/commit/809801fa910c221735017092c911fa8d5b387ad9))
* **auth:** resolve row permissions once per list for tasks and meter readings ([#573](https://github.com/marcel-breuer/metricove/issues/573)) ([fb8a36e](https://github.com/marcel-breuer/metricove/commit/fb8a36e8158c85ad53a46bf4c72df806902d8dd5))
* **shopping:** load who checked list items in one query ([#571](https://github.com/marcel-breuer/metricove/issues/571)) ([a2a7ae0](https://github.com/marcel-breuer/metricove/commit/a2a7ae02fe094c6ece44006e61acee41ce6e4096))
* **tasks:** stop loading completion history that no task response reads ([#570](https://github.com/marcel-breuer/metricove/issues/570)) ([0061f13](https://github.com/marcel-breuer/metricove/commit/0061f13fa7a5192f773d9a7dedff783563c8f3f4))
* **web:** load Shopping once and compute category edges in one pass ([#574](https://github.com/marcel-breuer/metricove/issues/574)) ([5100b2f](https://github.com/marcel-breuer/metricove/commit/5100b2f95b90c5e08bcb83955f38d691e4284f2a)), refs [#565](https://github.com/marcel-breuer/metricove/issues/565)

## [0.44.3](https://github.com/marcel-breuer/metricove/compare/metricove-v0.44.2...metricove-v0.44.3) (2026-12-24)


### Bug Fixes

* **compose:** stop the scheduler on SIGTERM instead of waiting 30s ([#550](https://github.com/marcel-breuer/metricove/issues/550)) ([bc07f85](https://github.com/marcel-breuer/metricove/commit/bc07f855d45afcafe0b789b1d97a1e942c76e6cd))

## [0.44.2](https://github.com/marcel-breuer/metricove/compare/metricove-v0.44.1...metricove-v0.44.2) (2026-12-23)


### Bug Fixes

* **mcp:** record correct outcomes in the activity history ([4d00320](https://github.com/marcel-breuer/metricove/commit/4d003202f41851ceaaf603f36482c83cd4458cdc))
* **web:** format displayed numbers with user settings ([ce2ddee](https://github.com/marcel-breuer/metricove/commit/ce2ddee6f934f43a7639103f185ec71809f1b8a3))

## [0.44.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.44.0...metricove-v0.44.1) (2026-12-23)


### Bug Fixes

* **mcp:** accept clients that start with an initialize handshake ([36753de](https://github.com/marcel-breuer/metricove/commit/36753deb0d712a590979f4cac714186a8f01b753))
* **mcp:** accept clients that start with an initialize handshake ([70816a0](https://github.com/marcel-breuer/metricove/commit/70816a0b0aca796e97178f702c875f9f767a7914))

## [0.44.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.43.1...metricove-v0.44.0) (2026-12-23)


### Features

* **web:** simplify MCP token creation and permissions ([#530](https://github.com/marcel-breuer/metricove/issues/530)) ([141a2cc](https://github.com/marcel-breuer/metricove/commit/141a2cc1ffdbfc1586a048f3dbc87371c19a017d)), refs [#529](https://github.com/marcel-breuer/metricove/issues/529)

## [0.43.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.43.0...metricove-v0.43.1) (2026-12-21)


### Bug Fixes

* **web:** let task row actions wrap at large text sizes ([#525](https://github.com/marcel-breuer/metricove/issues/525)) ([a207724](https://github.com/marcel-breuer/metricove/commit/a2077245267ecfa624dbb866fc9d200b9fd6606d))

## [0.43.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.42.1...metricove-v0.43.0) (2026-12-21)


### Features

* **shopping:** categorize items and undo deletion ([#522](https://github.com/marcel-breuer/metricove/issues/522)) ([020b4ed](https://github.com/marcel-breuer/metricove/commit/020b4ed59281ae1a81a8407292360ac10595b573))

## [0.42.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.42.0...metricove-v0.42.1) (2026-12-20)


### Bug Fixes

* **web:** include the visible label in the system theme button name ([#516](https://github.com/marcel-breuer/metricove/issues/516)) ([c496bb7](https://github.com/marcel-breuer/metricove/commit/c496bb781bcbfdd106dddea9795d0668643341a7))

## [0.42.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.41.0...metricove-v0.42.0) (2026-12-20)


### Features

* **reminders:** add snooze with MCP approval ([#512](https://github.com/marcel-breuer/metricove/issues/512)) ([1064dc6](https://github.com/marcel-breuer/metricove/commit/1064dc6326128302ebf60cb92f858a659ca2e104))


### Bug Fixes

* **web:** meet WCAG 2.1 AA non-text contrast, focus and dialog requirements ([#513](https://github.com/marcel-breuer/metricove/issues/513)) ([701531c](https://github.com/marcel-breuer/metricove/commit/701531c0b32a8f992f740ab722d3f4c69bb283c7))

## [0.41.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.40.1...metricove-v0.41.0) (2026-12-20)


### Features

* **mcp:** add reminder preview actions ([#507](https://github.com/marcel-breuer/metricove/issues/507)) ([3430bc3](https://github.com/marcel-breuer/metricove/commit/3430bc340a423c8fdf5af48d07b6e8681709d52b))
* **web:** customize the Today dashboard layout ([#509](https://github.com/marcel-breuer/metricove/issues/509)) ([5e6d86b](https://github.com/marcel-breuer/metricove/commit/5e6d86bc267a01cb5af04b661807b504b2f6a06c))

## [0.40.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.40.0...metricove-v0.40.1) (2026-12-20)


### Bug Fixes

* **web:** address shared accessibility audit findings ([#505](https://github.com/marcel-breuer/metricove/issues/505)) ([2be21f7](https://github.com/marcel-breuer/metricove/commit/2be21f7473ff986aed098b84d0025bdc93b8b42c))

## [0.40.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.39.0...metricove-v0.40.0) (2026-12-20)


### Features

* **mcp:** add show_visible_receipt read tool ([#497](https://github.com/marcel-breuer/metricove/issues/497)) ([7f83b24](https://github.com/marcel-breuer/metricove/commit/7f83b24720bd42fa08c024c9935be050d1252a76))
* **mcp:** batch previews approved and completed as one change ([#500](https://github.com/marcel-breuer/metricove/issues/500)) ([896e680](https://github.com/marcel-breuer/metricove/commit/896e6805ed411f0986108dc2b49c6f579c933f71))
* **mcp:** more resources and household workflow prompts ([#494](https://github.com/marcel-breuer/metricove/issues/494)) ([369904d](https://github.com/marcel-breuer/metricove/commit/369904dfdabda531b2c14ff41f1648d54e609d8e))

## [0.39.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.38.0...metricove-v0.39.0) (2026-12-20)


### Features

* **mcp:** approval inbox, bulk approval and completion on approval ([#484](https://github.com/marcel-breuer/metricove/issues/484)) ([31a834d](https://github.com/marcel-breuer/metricove/commit/31a834d2f2998532647623f2cc2e8d45b5a44f3b))
* **web:** rule-based quick add in command palette and mobile ([#492](https://github.com/marcel-breuer/metricove/issues/492)) ([b3323df](https://github.com/marcel-breuer/metricove/commit/b3323df705d59efe7978194299f62b14f44ef720))

## [0.38.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.37.0...metricove-v0.38.0) (2026-12-20)


### Features

* **analytics:** add period reports ([#485](https://github.com/marcel-breuer/metricove/issues/485)) ([873f134](https://github.com/marcel-breuer/metricove/commit/873f134a12bc4f0e7a784aeca8f046e494236e8a))
* **search:** group global search results by module ([#486](https://github.com/marcel-breuer/metricove/issues/486)) ([ec8c515](https://github.com/marcel-breuer/metricove/commit/ec8c515d2ec81910994a0048eacb9d36c7be144a))


### Bug Fixes

* **web:** make offline snapshots cloneable and best effort ([#489](https://github.com/marcel-breuer/metricove/issues/489)) ([16fdee3](https://github.com/marcel-breuer/metricove/commit/16fdee3437cbdec5ef6bce619a02354c03ce1934))

## [0.37.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.36.0...metricove-v0.37.0) (2026-12-20)


### Features

* **core:** in-app notification center ([#480](https://github.com/marcel-breuer/metricove/issues/480)) ([8c29a36](https://github.com/marcel-breuer/metricove/commit/8c29a3657261e2157d8ca260fa21c0171d2e64d1))
* **web:** installable PWA with offline shopping and tasks ([#481](https://github.com/marcel-breuer/metricove/issues/481)) ([69dc761](https://github.com/marcel-breuer/metricove/commit/69dc761be26dc1eac691cdecfd34297eede35b18))
* **web:** undo toast for shopping check-off and note archive ([#488](https://github.com/marcel-breuer/metricove/issues/488)) ([06a530c](https://github.com/marcel-breuer/metricove/commit/06a530c4a58f723566ef46299b9ae410acaeee5f))


### Bug Fixes

* **web:** use $app/manifest in the service worker so the production build succeeds ([#487](https://github.com/marcel-breuer/metricove/issues/487)) ([e0f855f](https://github.com/marcel-breuer/metricove/commit/e0f855f75919081978f586220c6d882a5163267c))

## [0.36.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.35.0...metricove-v0.36.0) (2026-12-20)


### Features

* **mcp:** add activity log ([#477](https://github.com/marcel-breuer/metricove/issues/477)) ([aab886c](https://github.com/marcel-breuer/metricove/commit/aab886c307f02f47a6bb999acd8fb0ce449a792b))

## [0.35.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.34.0...metricove-v0.35.0) (2026-12-20)


### Features

* **onboarding:** add setup checklist ([#478](https://github.com/marcel-breuer/metricove/issues/478)) ([131d2b2](https://github.com/marcel-breuer/metricove/commit/131d2b211aca61fea0297ab83a496ca4bc6a758e))

## [0.34.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.33.0...metricove-v0.34.0) (2026-12-20)


### Features

* **mcp:** compact tool profile with cross-module search and get ([#475](https://github.com/marcel-breuer/metricove/issues/475)) ([79ab315](https://github.com/marcel-breuer/metricove/commit/79ab3159c50b041339528b6160f8636023e1ff8e))
* **mcp:** scope presets for token creation ([#474](https://github.com/marcel-breuer/metricove/issues/474)) ([dc8b707](https://github.com/marcel-breuer/metricove/commit/dc8b707e78ed954e7f4c554cbcf1cda6ffc0b81c))

## [0.33.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.32.0...metricove-v0.33.0) (2026-12-15)


### Features

* add permission-filtered Today dashboard ([#398](https://github.com/marcel-breuer/metricove/issues/398)) ([e080b99](https://github.com/marcel-breuer/metricove/commit/e080b99730071c02acf5d0545aed2c41f8c06b7b))
* **core:** export visible data as CSV or JSON ([#431](https://github.com/marcel-breuer/metricove/issues/431)) ([cbdcaf0](https://github.com/marcel-breuer/metricove/commit/cbdcaf0249aae5181242b0002e78b7afd5f2b2d5))
* **food:** add permission gated module cross-links ([#408](https://github.com/marcel-breuer/metricove/issues/408)) ([f0edc34](https://github.com/marcel-breuer/metricove/commit/f0edc34b781166234bc4b2ca8fc48e6830f35445))
* **food:** central ingredient editing with usage overview and single source of truth ([#378](https://github.com/marcel-breuer/metricove/issues/378)) ([c02005e](https://github.com/marcel-breuer/metricove/commit/c02005e7524fb2eee2bfd87df521eec750fa7c66)), closes [#377](https://github.com/marcel-breuer/metricove/issues/377)
* **food:** filter ingredient catalog by category ([#392](https://github.com/marcel-breuer/metricove/issues/392)) ([c08e349](https://github.com/marcel-breuer/metricove/commit/c08e349a739335999a7f6cea592e4b7b367f7ee6))
* **food:** filter ingredient catalog by usage and sort by name ([#395](https://github.com/marcel-breuer/metricove/issues/395)) ([5601459](https://github.com/marcel-breuer/metricove/commit/5601459ee93fda79af380bdac3fd8db62917014a))
* **food:** scale and convert recipe shopping quantities ([#411](https://github.com/marcel-breuer/metricove/issues/411)) ([14f2af2](https://github.com/marcel-breuer/metricove/commit/14f2af24345e1e28470fb98af92abe1900b34bd8))
* **mcp:** accept fuel details in vehicle cost tools ([#441](https://github.com/marcel-breuer/metricove/issues/441)) ([4cc3365](https://github.com/marcel-breuer/metricove/commit/4cc3365656dd3b31a8f8febec38c3de0a4bac856)), closes [#438](https://github.com/marcel-breuer/metricove/issues/438)
* **mcp:** add per-module MCP permission levels ([#443](https://github.com/marcel-breuer/metricove/issues/443)) ([9d5aa53](https://github.com/marcel-breuer/metricove/commit/9d5aa5305c37ae2b4fe5334dede7420f19acb7a3)), closes [#439](https://github.com/marcel-breuer/metricove/issues/439)
* paginate ingredient catalog ([#400](https://github.com/marcel-breuer/metricove/issues/400)) ([f7d37b2](https://github.com/marcel-breuer/metricove/commit/f7d37b2de691df9382cd317801e26f6a937fd523)), closes [#399](https://github.com/marcel-breuer/metricove/issues/399)
* **pantry:** minimum stock with low-stock reminders and shopping suggestions ([#426](https://github.com/marcel-breuer/metricove/issues/426)) ([a873122](https://github.com/marcel-breuer/metricove/commit/a873122be7a2abc9e9cc41d70d9309d62523df42))
* **receipts:** show linked expense details ([#410](https://github.com/marcel-breuer/metricove/issues/410)) ([42d576e](https://github.com/marcel-breuer/metricove/commit/42d576ecd7f80137abff293c104b87e5ee4a24ee))
* **recipes:** mark as cooked deducts pantry stock and reports missing items ([#430](https://github.com/marcel-breuer/metricove/issues/430)) ([5efe3ed](https://github.com/marcel-breuer/metricove/commit/5efe3edc8c848d41380341ea37f2c5b316207087))
* **search:** add permission-aware command palette ([#406](https://github.com/marcel-breuer/metricove/issues/406)) ([da808cc](https://github.com/marcel-breuer/metricove/commit/da808ccd43b88559fcc9cf0a7fe992212a71478c)), closes [#370](https://github.com/marcel-breuer/metricove/issues/370)
* **utilities:** tariffs with cost, yearly forecast and advance-payment check ([#427](https://github.com/marcel-breuer/metricove/issues/427)) ([5f13585](https://github.com/marcel-breuer/metricove/commit/5f135851ae54b6842c8f4e25dc5b6b1447989c41))
* **vehicles:** total cost of ownership per km and per year ([#428](https://github.com/marcel-breuer/metricove/issues/428)) ([50b67bf](https://github.com/marcel-breuer/metricove/commit/50b67bf07f0699eaec9da63f6638cf597fb63479))
* **vehicles:** track electric charging costs ([#420](https://github.com/marcel-breuer/metricove/issues/420)) ([225c8ed](https://github.com/marcel-breuer/metricove/commit/225c8ed2f2057261ccc31a6302f3e5dc2810f854))
* **web:** add context-aware create menu ([#362](https://github.com/marcel-breuer/metricove/issues/362)) ([#391](https://github.com/marcel-breuer/metricove/issues/391)) ([b4d2527](https://github.com/marcel-breuer/metricove/commit/b4d2527c8868f7b72c07f9f160941c18d1581fa5))
* **web:** add mobile navigation bar and compact header ([#407](https://github.com/marcel-breuer/metricove/issues/407)) ([944f9ab](https://github.com/marcel-breuer/metricove/commit/944f9ab19b03398240395a0400cfeeed32a250ed))
* **web:** add tabbed record detail pages ([#397](https://github.com/marcel-breuer/metricove/issues/397)) ([40a6fb1](https://github.com/marcel-breuer/metricove/commit/40a6fb13cd53e4d3befa4ce2cb2ffc7f3690a488))
* **web:** add task filter presets and neutral pantry stats ([#396](https://github.com/marcel-breuer/metricove/issues/396)) ([8d35e8e](https://github.com/marcel-breuer/metricove/commit/8d35e8e4c272eafd82e2ca497bb055b2ebd7acb6))
* **web:** compact meal planning view ([#401](https://github.com/marcel-breuer/metricove/issues/401)) ([eb9dcf7](https://github.com/marcel-breuer/metricove/commit/eb9dcf742b9a0f4bd2b6d7306e6aa55deeee7f26)), closes [#372](https://github.com/marcel-breuer/metricove/issues/372)
* **web:** group admin modules by life area ([#365](https://github.com/marcel-breuer/metricove/issues/365)) ([#390](https://github.com/marcel-breuer/metricove/issues/390)) ([493407a](https://github.com/marcel-breuer/metricove/commit/493407aecc1f188c5fd9bf0b6cccf3ee59b9763a))
* **web:** group sidebar navigation by life area ([#361](https://github.com/marcel-breuer/metricove/issues/361)) ([88d55f0](https://github.com/marcel-breuer/metricove/commit/88d55f04c8986c943035b25300efc845af8c578f))
* **web:** unify receipt upload and archive filters ([#403](https://github.com/marcel-breuer/metricove/issues/403)) ([41443db](https://github.com/marcel-breuer/metricove/commit/41443dbedcc34f3e270c922fe8a2528fc8bdb70a)), closes [#368](https://github.com/marcel-breuer/metricove/issues/368)


### Bug Fixes

* **analytics:** include all vehicle mileage sources ([#415](https://github.com/marcel-breuer/metricove/issues/415)) ([b3f718b](https://github.com/marcel-breuer/metricove/commit/b3f718bb5129de91cec304c2479d328b4a6c95db))
* **ci:** build platform-independent image stages natively to stop ARM64 hangs ([#434](https://github.com/marcel-breuer/metricove/issues/434)) ([68bf617](https://github.com/marcel-breuer/metricove/commit/68bf617c0af74f8aa50ab146a0182c50535ea7ad))
* household-wide measurement units and unified settings structure ([#383](https://github.com/marcel-breuer/metricove/issues/383)) ([ea0d2c3](https://github.com/marcel-breuer/metricove/commit/ea0d2c356c41c533b0bb4eadbc516e97affe0f40))
* **recipes:** format cook preview ingredient amounts and units ([f492472](https://github.com/marcel-breuer/metricove/commit/f492472805c76f18baf46e2d309672a7beff26da))
* **recipes:** format ingredient amounts and units in mark-as-cooked dialog ([9a3c397](https://github.com/marcel-breuer/metricove/commit/9a3c397201b9f0e4a2a145467a876a4812ade6cd))
* **vehicles:** allow editing fuel and other non-charging costs ([#442](https://github.com/marcel-breuer/metricove/issues/442)) ([e6810a1](https://github.com/marcel-breuer/metricove/commit/e6810a12be7ebc28bb7187028b12bfaf89086103)), closes [#440](https://github.com/marcel-breuer/metricove/issues/440)
* **vehicles:** distribute mileage across calendar months ([#388](https://github.com/marcel-breuer/metricove/issues/388)) ([fe49635](https://github.com/marcel-breuer/metricove/commit/fe4963539a7740761c9667b4a12a93a049ba7842)), closes [#386](https://github.com/marcel-breuer/metricove/issues/386)
* **web:** align pinned analytics card radius ([#413](https://github.com/marcel-breuer/metricove/issues/413)) ([e0515e9](https://github.com/marcel-breuer/metricove/commit/e0515e916aee4ee2b4e3bc08d1d19c9ea8960efd))
* **web:** hide navigation scrollbars ([#417](https://github.com/marcel-breuer/metricove/issues/417)) ([060f29e](https://github.com/marcel-breuer/metricove/commit/060f29ef5854151b9af12b3719055b3aaffc3ce5))
* **web:** polish charging cost line in vehicle costs list ([0270006](https://github.com/marcel-breuer/metricove/commit/02700065801d7f6a748c2b22817e552ee1ccac47)), closes [#432](https://github.com/marcel-breuer/metricove/issues/432)
* **web:** remove ingredient catalog links ([#384](https://github.com/marcel-breuer/metricove/issues/384)) ([a40207c](https://github.com/marcel-breuer/metricove/commit/a40207c6ef30161b56167b77038deafb8aebbcd4))
* **web:** remove ingredient catalog links from recipe details ([c1f2246](https://github.com/marcel-breuer/metricove/commit/c1f2246cb1545a3313e316778fe3d0e44b8a09f6))
* **web:** show highest module access level ([#360](https://github.com/marcel-breuer/metricove/issues/360)) ([e8d0317](https://github.com/marcel-breuer/metricove/commit/e8d0317a479a1a1c0f6dbcecc1f18be93950a030))

## [0.32.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.31.2...metricove-v0.32.0) (2026-12-04)


### Features

* **web:** show hover tooltips with exact values on charts ([#352](https://github.com/marcel-breuer/metricove/issues/352)) ([9c0592b](https://github.com/marcel-breuer/metricove/commit/9c0592bb3330ff2c6b48dae4d59fd3095a58d754))


### Bug Fixes

* case-insensitive ingredient search on PostgreSQL, apply Pint, refresh PHPStan baseline ([59e6aef](https://github.com/marcel-breuer/metricove/commit/59e6aef4a8150ecdd090f0c0b2a6ac052a38b7d0))
* case-insensitive ingredient search on PostgreSQL, apply Pint, refresh PHPStan baseline ([#357](https://github.com/marcel-breuer/metricove/issues/357)) ([b37a99d](https://github.com/marcel-breuer/metricove/commit/b37a99d6e4cb26002e9eb42f5a4e730e084e44d7))


### Documentation

* update README status and module table to implemented state ([#353](https://github.com/marcel-breuer/metricove/issues/353)) ([fc53051](https://github.com/marcel-breuer/metricove/commit/fc530514580fea0a8a5f6cb1a7911fba088106a7))
* update README status and module table to implemented state ([#353](https://github.com/marcel-breuer/metricove/issues/353)) ([e414a5e](https://github.com/marcel-breuer/metricove/commit/e414a5e5c96861a1ef2f0d4eb2150d6678fc383a))

## [0.31.2](https://github.com/marcel-breuer/metricove/compare/metricove-v0.31.1...metricove-v0.31.2) (2026-11-30)


### Bug Fixes

* **vehicles:** show fuel and service mileage in the odometer timeline and chart ([#349](https://github.com/marcel-breuer/metricove/issues/349)) ([6a05914](https://github.com/marcel-breuer/metricove/commit/6a059143c43f8ab431a69cbc7795e2db516dfb78))
* **web:** bundle markdown-it into the server build so hard reloads stop returning 500 ([#350](https://github.com/marcel-breuer/metricove/issues/350)) ([bc96509](https://github.com/marcel-breuer/metricove/commit/bc96509a97f23b1304ea36812196cc88b4812f3c))

## [0.31.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.31.0...metricove-v0.31.1) (2026-11-30)


### Bug Fixes

* **vehicles:** name the object in quick actions and localize fuel summary ([#346](https://github.com/marcel-breuer/metricove/issues/346)) ([c13eb74](https://github.com/marcel-breuer/metricove/commit/c13eb7431568ecaf3080066928447bded367a93c))
* **vehicles:** show newest mileage from fuel and service entries in the overview ([#347](https://github.com/marcel-breuer/metricove/issues/347)) ([61e5536](https://github.com/marcel-breuer/metricove/commit/61e553637cbd5dfb32ce12c9f050cb3b80fce174))

## [0.31.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.30.0...metricove-v0.31.0) (2026-11-30)


### Features

* **food:** add central ingredient catalog API ([#343](https://github.com/marcel-breuer/metricove/issues/343)) ([b572a15](https://github.com/marcel-breuer/metricove/commit/b572a150597d2753ef2ada2da899ae5888700b81))
* **food:** add ingredient catalog UI ([#345](https://github.com/marcel-breuer/metricove/issues/345)) ([9d1eb4b](https://github.com/marcel-breuer/metricove/commit/9d1eb4b2a47c742caeb7a9bff1a6c82bdcf49c8d))
* **food:** standardize units and quantities ([#341](https://github.com/marcel-breuer/metricove/issues/341)) ([60013ad](https://github.com/marcel-breuer/metricove/commit/60013adb7eae64d775f1d92e5bd66978441941ba))
* **frontend:** standardize profile page layout ([#335](https://github.com/marcel-breuer/metricove/issues/335)) ([c03a89a](https://github.com/marcel-breuer/metricove/commit/c03a89a2e8368065b366ea15b1b83b025a814264))
* **shopping:** improve list overview and translation coverage ([#342](https://github.com/marcel-breuer/metricove/issues/342)) ([2e13302](https://github.com/marcel-breuer/metricove/commit/2e13302010f4ebc5b1b5d5db672a7e1e58e209c3))
* **vehicles:** standardize vehicle entry modals ([#338](https://github.com/marcel-breuer/metricove/issues/338)) ([d1d96f3](https://github.com/marcel-breuer/metricove/commit/d1d96f3e5691bc94d5e40bd3ae8287e0878835d2))


### Bug Fixes

* **ci:** stop release PR merge from waiting for a compose-build run that never exists ([#344](https://github.com/marcel-breuer/metricove/issues/344)) ([d8b6f0b](https://github.com/marcel-breuer/metricove/commit/d8b6f0b9d621ea21ddca254b91a5e2cfa1bdecf4))
* **meal-planning:** keep slot actions reachable ([#340](https://github.com/marcel-breuer/metricove/issues/340)) ([038a7a1](https://github.com/marcel-breuer/metricove/commit/038a7a1b49a14c490f746f2c07e3a5eb64336184))
* **vehicles:** neutralize quick action buttons ([#334](https://github.com/marcel-breuer/metricove/issues/334)) ([8b65cb6](https://github.com/marcel-breuer/metricove/commit/8b65cb616327c3d5fbd57eef467e56dc5657a47d))
* **web:** standardize action labels and styles ([#337](https://github.com/marcel-breuer/metricove/issues/337)) ([0d82ddd](https://github.com/marcel-breuer/metricove/commit/0d82ddd3ece11603cc0342da06ad5f45b1ce1938))

## [0.30.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.29.0...metricove-v0.30.0) (2026-11-27)


### Features

* **frontend:** build the UI on shadcn-svelte with the glass look ([#295](https://github.com/marcel-breuer/metricove/issues/295)) ([9a68dbb](https://github.com/marcel-breuer/metricove/commit/9a68dbb62da35da117411b5fabc4b44ad99afd6e))
* **frontend:** migrate admin settings and members pages to shadcn ([#320](https://github.com/marcel-breuer/metricove/issues/320)) ([2ef6a1d](https://github.com/marcel-breuer/metricove/commit/2ef6a1db54262400a713f7b4b154e27f46d489e6))
* **frontend:** migrate app shell navigation and menus to shadcn ([#301](https://github.com/marcel-breuer/metricove/issues/301)) ([619ea4b](https://github.com/marcel-breuer/metricove/commit/619ea4b5424c3afa24fec7c454a3ee28f8d9803e))
* **frontend:** migrate module editor forms to shadcn ([#304](https://github.com/marcel-breuer/metricove/issues/304)) ([4c65176](https://github.com/marcel-breuer/metricove/commit/4c651767114b7a95f4bf1ab513da06a5ef6d2e2b))
* **frontend:** migrate notes pages to shadcn ([#319](https://github.com/marcel-breuer/metricove/issues/319)) ([0280d97](https://github.com/marcel-breuer/metricove/commit/0280d9748acddc0c5d5902733c837152e9eea59b))
* **frontend:** migrate password pages to shadcn ([#318](https://github.com/marcel-breuer/metricove/issues/318)) ([f6aed76](https://github.com/marcel-breuer/metricove/commit/f6aed76c144b8c535fcc7a65a809dba5ba327ba5))
* **frontend:** migrate profile and assistant pages to shadcn ([#311](https://github.com/marcel-breuer/metricove/issues/311)) ([51ba202](https://github.com/marcel-breuer/metricove/commit/51ba202b911b94cbf56fc4cc11e8dcfddf126bd8))
* **frontend:** migrate remaining receipts, recipes and vehicles controls to shadcn ([#321](https://github.com/marcel-breuer/metricove/issues/321)) ([c11ec7f](https://github.com/marcel-breuer/metricove/commit/c11ec7f3ed410bc6215893882b62e32998f01e9b))
* **frontend:** migrate shared utilities to shadcn ([#303](https://github.com/marcel-breuer/metricove/issues/303)) ([dd2c60b](https://github.com/marcel-breuer/metricove/commit/dd2c60b4fefdee56500e405b4e24fda10a364364))
* **frontend:** migrate shopping, pantry and meal planning pages to shadcn ([#312](https://github.com/marcel-breuer/metricove/issues/312)) ([3c92611](https://github.com/marcel-breuer/metricove/commit/3c926114ad2bdfefaa92667b24437463c3038f4a))
* **frontend:** migrate tasks and reminders pages to shadcn ([#309](https://github.com/marcel-breuer/metricove/issues/309)) ([4a11d44](https://github.com/marcel-breuer/metricove/commit/4a11d444722c0eb70e5ccc2211ced804f02b2918))
* **frontend:** migrate tracking history and status UI to shadcn ([#302](https://github.com/marcel-breuer/metricove/issues/302)) ([eedc989](https://github.com/marcel-breuer/metricove/commit/eedc98920d34729fe5c717704ddfdc0f961f4442))
* **frontend:** migrate tracking, utilities and analytics pages to shadcn ([#310](https://github.com/marcel-breuer/metricove/issues/310)) ([5e4a0e7](https://github.com/marcel-breuer/metricove/commit/5e4a0e701b9beca36608aa7bdce375b66dbc46c5))
* **pantry:** delete pantry items ([#293](https://github.com/marcel-breuer/metricove/issues/293)) ([8e23d65](https://github.com/marcel-breuer/metricove/commit/8e23d65f8c34b863d78d6f1f25fe4c17b60b4b3f))

## [0.29.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.28.1...metricove-v0.29.0) (2026-11-23)


### Features

* **food:** add drag-and-drop planning and recipe sorting ([da40235](https://github.com/marcel-breuer/metricove/commit/da40235c1cbb225665ae3cfda244f7bfab96f783))
* **meal-planning:** move meals with drag and drop ([fce5dbb](https://github.com/marcel-breuer/metricove/commit/fce5dbbc806baecc406b988ad17a9e9e7c9b0cf8))
* **recipes:** add ingredient reordering ([#286](https://github.com/marcel-breuer/metricove/issues/286)) ([d422fdc](https://github.com/marcel-breuer/metricove/commit/d422fdc09619dad22aa0d6f4c60dba216b04cccf))
* refine household workflows ([#287](https://github.com/marcel-breuer/metricove/issues/287)) ([961892a](https://github.com/marcel-breuer/metricove/commit/961892a47ed5c4d34cbb5b9a931ce96604a00bbe))

## [0.28.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.28.0...metricove-v0.28.1) (2026-11-20)


### Bug Fixes

* **vehicles:** show fuel odometer readings ([e04808a](https://github.com/marcel-breuer/metricove/commit/e04808abe83641ac53be3a5ad34a464d881fb56e))
* **vehicles:** show fuel odometer readings ([7988297](https://github.com/marcel-breuer/metricove/commit/7988297ec13f6a41d28f24020332f7bd7625309d))

## [0.28.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.27.0...metricove-v0.28.0) (2026-11-19)


### Features

* add markdown editing for multiline content ([#276](https://github.com/marcel-breuer/metricove/issues/276)) ([7abe9da](https://github.com/marcel-breuer/metricove/commit/7abe9dadb24951daedb83bcf7b740e474488a6d0))

## [0.27.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.26.5...metricove-v0.27.0) (2026-11-16)


### Features

* REST API contract and MCP parity for AI operability ([#273](https://github.com/marcel-breuer/metricove/issues/273)) ([9b6f46a](https://github.com/marcel-breuer/metricove/commit/9b6f46a362a3688df7b19fe903754bcb9af9cbee))

## [0.26.5](https://github.com/marcel-breuer/metricove/compare/metricove-v0.26.4...metricove-v0.26.5) (2026-11-16)


### Bug Fixes

* support updated MCP SDK ([ea1a34f](https://github.com/marcel-breuer/metricove/commit/ea1a34faa93d6cdc7494c442efe767419a3f51c7))

## [0.26.4](https://github.com/marcel-breuer/metricove/compare/metricove-v0.26.3...metricove-v0.26.4) (2026-11-15)


### Bug Fixes

* **web:** unify responsive headers actions and dialogs ([61fdbfe](https://github.com/marcel-breuer/metricove/commit/61fdbfe170c7aa5707d3c34c15fd22634edd4cd4))
* **web:** unify responsive headers actions and dialogs ([0acb1ca](https://github.com/marcel-breuer/metricove/commit/0acb1cabb40f951e0d606b0580172fea99ada947))

## [0.26.3](https://github.com/marcel-breuer/metricove/compare/metricove-v0.26.2...metricove-v0.26.3) (2026-11-15)


### Bug Fixes

* **vehicles:** allow amount-only fuel costs ([#263](https://github.com/marcel-breuer/metricove/issues/263)) ([b44bae2](https://github.com/marcel-breuer/metricove/commit/b44bae2659de613039270a4770d68d05ed3bd29e))
* **vehicles:** serialize fuel flag as boolean digits ([#263](https://github.com/marcel-breuer/metricove/issues/263)) ([9551cc9](https://github.com/marcel-breuer/metricove/commit/9551cc9299019528b3d70bd30d92a42634ae8ed6))

## [0.26.2](https://github.com/marcel-breuer/metricove/compare/metricove-v0.26.1...metricove-v0.26.2) (2026-11-15)


### Bug Fixes

* **vehicles:** clarify optional fuel details ([#260](https://github.com/marcel-breuer/metricove/issues/260)) ([0a2f0fa](https://github.com/marcel-breuer/metricove/commit/0a2f0fa978c9641db74c36f23dba072b6536af3d))
* **vehicles:** restore cost dialog contrast ([#260](https://github.com/marcel-breuer/metricove/issues/260)) ([0e427c2](https://github.com/marcel-breuer/metricove/commit/0e427c266e7ac0b192c2e0e8f1c59d1304133ded))
* **vehicles:** restore dialog contrast and clarify fuel details ([6b0e2a6](https://github.com/marcel-breuer/metricove/commit/6b0e2a6c0097266fffe92595aedcfbb5f0fa40ad))

## [0.26.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.26.0...metricove-v0.26.1) (2026-11-10)


### Bug Fixes

* **compose:** generate Scribe docs on API startup ([321d60e](https://github.com/marcel-breuer/metricove/commit/321d60e3b0caef9e7469a32321d256d209504678))
* **compose:** retain base-image docs migration compatibility ([378ba5e](https://github.com/marcel-breuer/metricove/commit/378ba5e9174c09401d0ad128df3bead85040b211))


### Documentation

* **api:** standardize API reference on Scribe ([a6299ab](https://github.com/marcel-breuer/metricove/commit/a6299ab9af41e1012385b330cd72709b6a12009c))
* **api:** standardize API reference on Scribe ([08eeb9d](https://github.com/marcel-breuer/metricove/commit/08eeb9d438b30c3085abf976f12b899a183ce101))

## [0.26.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.25.0...metricove-v0.26.0) (2026-11-10)


### Features

* **mcp:** expose generated HTTP API reference ([d58826b](https://github.com/marcel-breuer/metricove/commit/d58826b18a4eebcfe3c656673a906746b599d47c))
* **mcp:** expose generated HTTP API reference ([382ebab](https://github.com/marcel-breuer/metricove/commit/382ebabb4fd2d5fb0d33e9dab85a01f57f1aa018))
* support recipe PDFs and vehicle invoices ([5e72c0f](https://github.com/marcel-breuer/metricove/commit/5e72c0f8b45c2aebeb42ad874f4ccc04a6ea07db))
* support recipe PDFs and vehicle invoices ([5e72c0f](https://github.com/marcel-breuer/metricove/commit/5e72c0f8b45c2aebeb42ad874f4ccc04a6ea07db))
* **vehicles:** support invoices and recipe PDFs ([a92d3b6](https://github.com/marcel-breuer/metricove/commit/a92d3b6a88a29c767802def087c362616b152bf8))

## [0.25.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.24.2...metricove-v0.25.0) (2026-11-10)


### Features

* **web:** apply shared translucent glass design ([a8d742a](https://github.com/marcel-breuer/metricove/commit/a8d742ace67c0b63bf2e7a2b3a8336e8676e20ae))
* **web:** apply shared translucent glass design ([a679429](https://github.com/marcel-breuer/metricove/commit/a679429ff6864c591ff247c3bec9fdd6212f43c4))

## [0.24.2](https://github.com/marcel-breuer/metricove/compare/metricove-v0.24.1...metricove-v0.24.2) (2026-11-10)


### Bug Fixes

* **release:** accept component-prefixed tags ([f1a7d2b](https://github.com/marcel-breuer/metricove/commit/f1a7d2bcd8dab39a107ac887298a2c89d665f07d))
* **release:** accept component-prefixed tags ([0311049](https://github.com/marcel-breuer/metricove/commit/031104979c348c92a751c3c3d88b41f567db0cb1))

## [0.24.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.24.0...metricove-v0.24.1) (2026-11-10)


### Bug Fixes

* **mcp:** repair docs route and expose live schemas ([8c76bea](https://github.com/marcel-breuer/metricove/commit/8c76bea1a344c3d082366594f273807bb255f188))
* **mcp:** repair docs route and expose live schemas ([8c76bea](https://github.com/marcel-breuer/metricove/commit/8c76bea1a344c3d082366594f273807bb255f188))
* **mcp:** repair docs route and expose live schemas ([29b04be](https://github.com/marcel-breuer/metricove/commit/29b04be120e1f1226d02d553d1108507b190d497))

## [0.24.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.23.1...metricove-v0.24.0) (2026-11-10)


### Features

* support private tracking attachments with OCR suggestions ([72e9ead](https://github.com/marcel-breuer/metricove/commit/72e9ead07ea7209ae569068d17110e491d8c30a2))
* **tracking:** add private attachments with OCR suggestions ([7eb3044](https://github.com/marcel-breuer/metricove/commit/7eb304479e265f6021f4e81ca6c83d295034cbb4))

## [0.23.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.23.0...metricove-v0.23.1) (2026-11-08)


### Bug Fixes

* **recipes:** keep edit and delete on detail page ([e446141](https://github.com/marcel-breuer/metricove/commit/e446141708e0acbbe58a66c02914871b6aeb2e95))
* **recipes:** keep edit and delete on detail page ([22e42a7](https://github.com/marcel-breuer/metricove/commit/22e42a7715c057d678c94e953274fb718fa333bc))

## [0.23.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.22.0...metricove-v0.23.0) (2026-11-08)


### Features

* **recipes:** allow changing visibility ([7f59f83](https://github.com/marcel-breuer/metricove/commit/7f59f836eaca5152440803c49206b7f946a9807c))
* **recipes:** allow changing visibility ([c65e754](https://github.com/marcel-breuer/metricove/commit/c65e754ded12e9380f32da4cd0d055f3f05cef7e))
* **vehicles:** calculate fuel costs and consumption ([64787eb](https://github.com/marcel-breuer/metricove/commit/64787eb17c13bb4f814edac1071e622fbac0bff7))
* **vehicles:** calculate fuel costs and consumption ([a16e4e5](https://github.com/marcel-breuer/metricove/commit/a16e4e5c6a75ca6bef3359cc22fe0a2e1e52ba92))
* **vehicles:** calculate fuel costs in forms ([72048d2](https://github.com/marcel-breuer/metricove/commit/72048d23f78ae44f85b236057a2b2516dbdb4835))


### Bug Fixes

* **vehicles:** preserve fuel markers when editing costs ([8758d5e](https://github.com/marcel-breuer/metricove/commit/8758d5e531eb2a77499a6e5e83fbbe49d32707b0))

## [0.22.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.21.0...metricove-v0.22.0) (2026-11-08)


### ⚠ BREAKING CHANGES

* **import:** POST /api/import/notion/food/preview, POST /api/import/notion/food/import and the preview_import_notion_recipes MCP tool are removed.

### refactor

* **import:** remove Notion food import ([b7f667d](https://github.com/marcel-breuer/metricove/commit/b7f667d3c54df9bdb794be51066ad9e0044e7e3b))


### Features

* **ui:** add glass surfaces across the app ([5145488](https://github.com/marcel-breuer/metricove/commit/514548860ea9e2c57882ef5dcacde32b79d005da))
* **ui:** refresh the interface with glass surfaces ([e12c118](https://github.com/marcel-breuer/metricove/commit/e12c118ddfc7093861ff41563ffff339a911fd53))
* **vehicles:** edit existing vehicle costs ([eef9a92](https://github.com/marcel-breuer/metricove/commit/eef9a920995edc615d22a5bb30046dbeb01dbe5b))
* **vehicles:** edit existing vehicle costs ([8530333](https://github.com/marcel-breuer/metricove/commit/85303338d189776d01addb80290a0626c2e44cd8))
* **vehicles:** edit existing vehicle costs ([#229](https://github.com/marcel-breuer/metricove/issues/229)) ([eef9a92](https://github.com/marcel-breuer/metricove/commit/eef9a920995edc615d22a5bb30046dbeb01dbe5b))
* **web:** add fullscreen modal variant for create and edit forms ([96c9f08](https://github.com/marcel-breuer/metricove/commit/96c9f085e23a6c4082b22a44e166eb9dc0f9d8f6))
* **web:** fullscreen create/edit modals and detail subpages ([67adef8](https://github.com/marcel-breuer/metricove/commit/67adef855fb762b0b85b8f73fff120c3fcdec879))
* **web:** move recipe and note details to subpages ([d429e87](https://github.com/marcel-breuer/metricove/commit/d429e87e1b5469c43eaf35541800deaddbd351ef))
* **web:** use fullscreen modals for module create and edit forms ([8b642d6](https://github.com/marcel-breuer/metricove/commit/8b642d6f450ff4e2859ad013766859955dc3bf19))


### Bug Fixes

* **vehicles:** clarify paired fuel details ([bf0959c](https://github.com/marcel-breuer/metricove/commit/bf0959ca195a1fe16cb45817a60c509d4235211f))
* **web:** use full width for recipe cards on desktop ([9e14660](https://github.com/marcel-breuer/metricove/commit/9e146608a2238d0c7bfaac715f45b7b6941fcf19))
* **web:** use full width for recipe cards on desktop ([0f98028](https://github.com/marcel-breuer/metricove/commit/0f980283adf1aef227bcc86dad7d1e9742f9262f)), closes [#215](https://github.com/marcel-breuer/metricove/issues/215)

## [0.21.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.20.0...metricove-v0.21.0) (2026-11-08)


### Features

* **mcp:** import Notion recipes ([5bcbd07](https://github.com/marcel-breuer/metricove/commit/5bcbd07f7a9e56214138edee1e8eba9b57dc8780)), closes [#208](https://github.com/marcel-breuer/metricove/issues/208)
* **mcp:** import Notion recipes ([bced568](https://github.com/marcel-breuer/metricove/commit/bced5686770fa2e35a900a0316c738db95a719d9))
* **web:** unify mobile UI and shared components ([95a1b6a](https://github.com/marcel-breuer/metricove/commit/95a1b6a359401260c43a5fd1ddca0049dbd4b70e))
* **web:** unify mobile UI and shared components ([8660e70](https://github.com/marcel-breuer/metricove/commit/8660e7049d319d975d57a91129692692405980bf)), closes [#212](https://github.com/marcel-breuer/metricove/issues/212)


### Bug Fixes

* preserve incomplete Notion recipes for review ([a8e28d3](https://github.com/marcel-breuer/metricove/commit/a8e28d3d8c6a453a6157d82a4442f9fe24f77184))
* **recipes:** import incomplete source recipes ([99f0ad5](https://github.com/marcel-breuer/metricove/commit/99f0ad5b6163255aaeffe96c97f4df87bbcdd35d))
* **recipes:** preserve missing servings for review ([72a37b7](https://github.com/marcel-breuer/metricove/commit/72a37b7709f0cf70f6fa03b7249239f84138524e))

## [0.20.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.19.0...metricove-v0.20.0) (2026-11-06)


### Features

* **mcp:** add notes and receipts workflows ([69ba3f5](https://github.com/marcel-breuer/metricove/commit/69ba3f5a12bff1f661869723a1222e374215fb0f))
* **mcp:** expose all enabled module workflows ([e5f8b7b](https://github.com/marcel-breuer/metricove/commit/e5f8b7b97c3f6545ffc9c7241ba7bb312f76066e))
* **mcp:** expose permission-scoped module workflows ([bdebdd1](https://github.com/marcel-breuer/metricove/commit/bdebdd1f84b2fe4cd56ad0d17170f48317a81b6c))


### Bug Fixes

* **i18n:** translate restored pantry page ([f0a64d3](https://github.com/marcel-breuer/metricove/commit/f0a64d33e8c7e2f175b10ae5ae05d3ead283482a))

## [0.19.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.18.0...metricove-v0.19.0) (2026-11-06)


### Features

* add review-first Notion food import ([b77af59](https://github.com/marcel-breuer/metricove/commit/b77af593395a4c64a7584865a41089731e29a3b1))
* **import:** add review-first Notion food import ([b77af59](https://github.com/marcel-breuer/metricove/commit/b77af593395a4c64a7584865a41089731e29a3b1))
* **import:** add review-first Notion food import ([f3db8f8](https://github.com/marcel-breuer/metricove/commit/f3db8f82ef84c66049f747e8c4a952d2aaa80c82))

## [0.18.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.17.0...metricove-v0.18.0) (2026-11-06)


### Features

* **shopping:** allow quantity adjustments for meal suggestions ([45f3d13](https://github.com/marcel-breuer/metricove/commit/45f3d13c0a3adf3497a331abd6a86128d3f9a3dd))
* **shopping:** allow quantity adjustments for meal suggestions ([45f3d13](https://github.com/marcel-breuer/metricove/commit/45f3d13c0a3adf3497a331abd6a86128d3f9a3dd))
* **shopping:** allow quantity adjustments for meal suggestions ([01e02ec](https://github.com/marcel-breuer/metricove/commit/01e02eccee7813d97ffc0c65237da0e14e76a47f))


### Bug Fixes

* **deps:** update Symfony security patches ([7035677](https://github.com/marcel-breuer/metricove/commit/7035677a6f87b572d017868d9e1abb727548ea99))

## [0.17.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.16.1...metricove-v0.17.0) (2026-11-02)


### Features

* improve household workflows and remove Pantry ([97ba39e](https://github.com/marcel-breuer/metricove/commit/97ba39e5b51ca2ee9528fdc895f891f1777fea32))
* **workflows:** improve household workflows and remove pantry ([04423b4](https://github.com/marcel-breuer/metricove/commit/04423b4f8a097a3291450161e85a5656199c6e0b))

## [0.16.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.16.0...metricove-v0.16.1) (2026-11-02)


### Bug Fixes

* **web:** improve mobile-first tracking and vehicle layouts ([0c3e5af](https://github.com/marcel-breuer/metricove/commit/0c3e5aff0357d5aca10323003701458cf08b1149))
* **web:** improve mobile-first tracking and vehicle layouts ([87ff35c](https://github.com/marcel-breuer/metricove/commit/87ff35cfc1a8c40db4103f85ebff662d9cd8db47))

## [0.16.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.15.0...metricove-v0.16.0) (2026-11-02)


### Features

* **analytics:** add annual distance trend and projection ([f6a7549](https://github.com/marcel-breuer/metricove/commit/f6a754980a8dc9cf78ec5111f0e9bd0be6e5f399))
* **analytics:** add annual distance trend and projection ([f6a7549](https://github.com/marcel-breuer/metricove/commit/f6a754980a8dc9cf78ec5111f0e9bd0be6e5f399))
* **analytics:** add annual distance trend and projection ([eebf384](https://github.com/marcel-breuer/metricove/commit/eebf3840498e9eab80295adfe77a5d4e44a02042))


### Bug Fixes

* **forms:** localize decimal inputs and dates ([ec01bad](https://github.com/marcel-breuer/metricove/commit/ec01bad2111dc6c218e00ac98736ee846d83b1ea))
* **forms:** localize decimal inputs and dates ([ec01bad](https://github.com/marcel-breuer/metricove/commit/ec01bad2111dc6c218e00ac98736ee846d83b1ea))
* **forms:** localize decimal inputs and dates ([cd9c165](https://github.com/marcel-breuer/metricove/commit/cd9c165d24fbd0858b3c0db01336be2fb57587b2))

## [0.15.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.14.0...metricove-v0.15.0) (2026-11-02)


### Features

* **settings:** add icons to preference selectors ([e1b0eb0](https://github.com/marcel-breuer/metricove/commit/e1b0eb05e07d74ffcfc495e13941bd4221c529b8))
* **settings:** add icons to preference selectors ([e1b0eb0](https://github.com/marcel-breuer/metricove/commit/e1b0eb05e07d74ffcfc495e13941bd4221c529b8))
* **settings:** add icons to preference selectors ([ccc74d3](https://github.com/marcel-breuer/metricove/commit/ccc74d354c8d905179709f4a8e1ab84fbd09af57))


### Bug Fixes

* **auth:** redirect sign-in and registration to dashboard ([45bcb35](https://github.com/marcel-breuer/metricove/commit/45bcb35ba281f6fec34e2ca7ecc2bac8d83e5397)), closes [#175](https://github.com/marcel-breuer/metricove/issues/175)
* **auth:** redirect sign-in and registration to dashboard ([a02ff10](https://github.com/marcel-breuer/metricove/commit/a02ff10bba8168aeaa1a2050bf8ae430e40cf17d))

## [0.14.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.13.0...metricove-v0.14.0) (2026-10-30)


### Features

* **ops:** add one-command Docker startup ([f8bcf73](https://github.com/marcel-breuer/metricove/commit/f8bcf739b4a953dfe772067b3283c0706b0c25ea))
* **ops:** add one-command Docker startup ([#169](https://github.com/marcel-breuer/metricove/issues/169)) ([f8bcf73](https://github.com/marcel-breuer/metricove/commit/f8bcf739b4a953dfe772067b3283c0706b0c25ea))
* **ops:** add one-command Docker startup ([#169](https://github.com/marcel-breuer/metricove/issues/169)) ([b538208](https://github.com/marcel-breuer/metricove/commit/b538208a54db6189167cc436f70c6b41148e9be8))

## [0.13.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.12.0...metricove-v0.13.0) (2026-10-30)


### Features

* streamline vehicle actions and history ([ce7e820](https://github.com/marcel-breuer/metricove/commit/ce7e820813f981d553ee78656a5c195700dd07ac))
* **vehicles:** keep quick actions visible and page histories ([9bd1308](https://github.com/marcel-breuer/metricove/commit/9bd1308da60db2d66d07d537da57d29ff7385e79))

## [0.12.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.11.0...metricove-v0.12.0) (2026-10-29)


### Features

* add private notes and task checklists ([1ffb2d4](https://github.com/marcel-breuer/metricove/commit/1ffb2d404a0404af4baf93c1b066bfe0180c51b3))
* add private notes and task checklists with reminders ([03c8b6c](https://github.com/marcel-breuer/metricove/commit/03c8b6c03bbf6c46c9edcae917e70ad3962a37c3))


### Documentation

* clarify notes search behavior ([27214d5](https://github.com/marcel-breuer/metricove/commit/27214d5a195b470c09f2c2e739dd18c60c26d969))
* **frontend:** add component reuse and i18n skill ([c430a8c](https://github.com/marcel-breuer/metricove/commit/c430a8c8e38a5e2209434046b2400ada8a1199d0))
* **frontend:** require reusable components and localization ([cf7c69f](https://github.com/marcel-breuer/metricove/commit/cf7c69f8db5540505d2d764544b41c4820465bb2))

## [0.11.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.10.1...metricove-v0.11.0) (2026-10-29)


### Features

* **receipts:** add household sharing and archive filters ([fbff1f8](https://github.com/marcel-breuer/metricove/commit/fbff1f8553d314afd6c9e7687a58ec7dcf28d023))
* **receipts:** add local OCR invoice scanning ([e84d566](https://github.com/marcel-breuer/metricove/commit/e84d5660bd120e6bfbc09ef23fafe3998480b8f5))
* **receipts:** add local OCR scanner and household sharing ([44787f3](https://github.com/marcel-breuer/metricove/commit/44787f31adb9a7258973a88ee73fcc81d85b97eb))
* **receipts:** complete archive linking and fuel details ([8c2c4a0](https://github.com/marcel-breuer/metricove/commit/8c2c4a0a24e1492235167015dc0b2a18ee992ad2))


### Bug Fixes

* **deps:** update Symfony MIME security patch ([0321c39](https://github.com/marcel-breuer/metricove/commit/0321c39df8b0d2dac23c8dafd5b8521bcc3e1f85))

## [0.10.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.10.0...metricove-v0.10.1) (2026-10-28)


### Bug Fixes

* make profile page state reactive ([7e64c2d](https://github.com/marcel-breuer/metricove/commit/7e64c2dd6d1e65bdd0de58d5ea8852334c9a3215))
* **profile:** restore profile state reactivity ([fd833ac](https://github.com/marcel-breuer/metricove/commit/fd833ac3d98625a267bb7c3d5e37fe99679eb927))

## [0.10.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.9.0...metricove-v0.10.0) (2026-10-26)


### Features

* **vehicles:** lazy-load odometer history ([#149](https://github.com/marcel-breuer/metricove/issues/149)) ([7413c31](https://github.com/marcel-breuer/metricove/commit/7413c31d4f81ccea7cf849eb42876ebc2ddea229))
* **vehicles:** paginate odometer history ([be4f240](https://github.com/marcel-breuer/metricove/commit/be4f2404237eb1009c1fce0147ececd2281ecd77))


### Bug Fixes

* **i18n:** translate odometer history errors ([b1f15f7](https://github.com/marcel-breuer/metricove/commit/b1f15f77ca9408564e8c1aabe012cebe2815d840))
* **vehicles:** preserve current main changes ([410c1d8](https://github.com/marcel-breuer/metricove/commit/410c1d8e19e8f9a60183ef8aa91e07cd73fee15b))
* **vehicles:** preserve full translations in history page ([67feadc](https://github.com/marcel-breuer/metricove/commit/67feadcc31f144d6ffab1046c6d3f3d3cb7fc150))
* **vehicles:** retain full German translations ([fdf533d](https://github.com/marcel-breuer/metricove/commit/fdf533d6d74501c3a93c576e16dd931e10d1c4cf))

## [0.9.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.8.0...metricove-v0.9.0) (2026-10-26)


### Features

* **tracking:** lazy-load history and add global create action ([#144](https://github.com/marcel-breuer/metricove/issues/144)) ([17cca79](https://github.com/marcel-breuer/metricove/commit/17cca7917b084376c4f889d2c78ebfc08b9b5ee6))
* **tracking:** lazy-load history and add global create action ([#144](https://github.com/marcel-breuer/metricove/issues/144)) ([1092398](https://github.com/marcel-breuer/metricove/commit/109239844428cded5db6e2a5a08656a7f3e8b683))
* **tracking:** lazy-load history and add global create action ([#146](https://github.com/marcel-breuer/metricove/issues/146)) ([17cca79](https://github.com/marcel-breuer/metricove/commit/17cca7917b084376c4f889d2c78ebfc08b9b5ee6))


### Bug Fixes

* **i18n:** translate all module dialogs and confirmation actions ([3f92c4d](https://github.com/marcel-breuer/metricove/commit/3f92c4dc0210cf26298d0eafdca10e3adf77a081))
* **i18n:** translate all module dialogs and confirmation actions ([220213f](https://github.com/marcel-breuer/metricove/commit/220213f52ba863e5431d530226a6254b92e31e76))


### Documentation

* **tracking:** clarify create permission enforcement ([#144](https://github.com/marcel-breuer/metricove/issues/144)) ([06cdc0d](https://github.com/marcel-breuer/metricove/commit/06cdc0d2ca1596463d06ad2d571b8d87bac8f0cc))
* **tracking:** restore complete module contract ([#144](https://github.com/marcel-breuer/metricove/issues/144)) ([1d03a07](https://github.com/marcel-breuer/metricove/commit/1d03a07ea004591f591c507a83a53f3106e91b9b))

## [0.8.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.7.1...metricove-v0.8.0) (2026-10-26)


### Features

* **security:** add admin-managed IP allowlist ([557966e](https://github.com/marcel-breuer/metricove/commit/557966eb8a9e479d083ba35e38d7b7f8c2cdbef1))
* **security:** add admin-managed IP allowlist ([8bb6659](https://github.com/marcel-breuer/metricove/commit/8bb66594dded30440b35bd14ae44642c92701f0a))

## [0.7.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.7.0...metricove-v0.7.1) (2026-10-24)


### Bug Fixes

* **web:** guard empty meal plan dates ([a8c3807](https://github.com/marcel-breuer/metricove/commit/a8c3807b45a3581e2a09a36706627bfe7ee8ea73))
* **web:** prevent Meal Planning SSR 500 ([10634bf](https://github.com/marcel-breuer/metricove/commit/10634bf0f45a60bb20cb144ed671460603446352))

## [0.7.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.6.0...metricove-v0.7.0) (2026-10-24)


### Features

* **recipes:** import recipes from URLs and PDFs ([feaf3e6](https://github.com/marcel-breuer/metricove/commit/feaf3e67843197b6242205792ef3dbb005356f01)), closes [#132](https://github.com/marcel-breuer/metricove/issues/132)
* **recipes:** import recipes from URLs and PDFs ([d1923bf](https://github.com/marcel-breuer/metricove/commit/d1923bf9a5573800219ac2bda9ff0c9d5c24ab6c))


### Bug Fixes

* **recipes:** satisfy static analysis for recipe import ([9dbee09](https://github.com/marcel-breuer/metricove/commit/9dbee09f909f3ae662e2b19782fcc72ca4c68718))
* **web:** translate recipe import workflow ([dce17bf](https://github.com/marcel-breuer/metricove/commit/dce17bf1012acc866527856b267de33d7c20d134)), closes [#134](https://github.com/marcel-breuer/metricove/issues/134)
* **web:** translate recipe import workflow ([db3f6ed](https://github.com/marcel-breuer/metricove/commit/db3f6ed08cdcb904de137a2259e04e4e022a889a))

## [0.6.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.5.0...metricove-v0.6.0) (2026-10-24)


### Features

* **core:** add permission-aware household reminders ([a0a7e85](https://github.com/marcel-breuer/metricove/commit/a0a7e85c9d13b9670e8bc007b967270071a526bd))
* **core:** refresh reminders on current main ([0d2f771](https://github.com/marcel-breuer/metricove/commit/0d2f771ef7a67de579a0807b7619f9bdb7a7e373))
* **import:** import finance transactions from CSV and CAMT.053 ([3f32a83](https://github.com/marcel-breuer/metricove/commit/3f32a83b065fa6fe76074da753f4e97e63aec4d7))
* **import:** refresh finance import on current main ([8325292](https://github.com/marcel-breuer/metricove/commit/8325292be2a1013a3634c8c42bb854ca96da3b94))
* **tasks:** add assigned recurring household tasks ([0d0182b](https://github.com/marcel-breuer/metricove/commit/0d0182bd5111c8aa99c71c0871c6a92d1a56138e))
* **tasks:** add assigned recurring household tasks ([2114955](https://github.com/marcel-breuer/metricove/commit/2114955f48dca449fd148409ad5247216c6cb797))
* **tracking:** add deletion and paged history ([6a63631](https://github.com/marcel-breuer/metricove/commit/6a636319d4f0b9aaf646ba2cbd55d9f394a767a8))
* **tracking:** add deletion and paged history ([#126](https://github.com/marcel-breuer/metricove/issues/126)) ([6a63631](https://github.com/marcel-breuer/metricove/commit/6a636319d4f0b9aaf646ba2cbd55d9f394a767a8))
* **tracking:** add deletion and paged history ([#126](https://github.com/marcel-breuer/metricove/issues/126)) ([9bedc37](https://github.com/marcel-breuer/metricove/commit/9bedc370817fe6e367a630e4fabe70b498b649a3))
* **web:** complete CRUD modal conversion ([49e312a](https://github.com/marcel-breuer/metricove/commit/49e312a20c044fedffd07ba923a6caf4a682a34a)), closes [#130](https://github.com/marcel-breuer/metricove/issues/130)
* **web:** finish modal conversion for CRUD workflows ([d0ddd4c](https://github.com/marcel-breuer/metricove/commit/d0ddd4cdbcccd328afab74b6bd355d66e42adff7))
* **web:** open CRUD workflows in modals ([0d9d5e7](https://github.com/marcel-breuer/metricove/commit/0d9d5e7aa46db804a74903d06afffc59e1d3e24a))
* **web:** open CRUD workflows in modals ([0d9d5e7](https://github.com/marcel-breuer/metricove/commit/0d9d5e7aa46db804a74903d06afffc59e1d3e24a))
* **web:** open CRUD workflows in modals ([b2bdd03](https://github.com/marcel-breuer/metricove/commit/b2bdd03a52c88ccbd99f31302f6a264ecffe09ed))


### Bug Fixes

* **tracking:** keep paged history consumers compatible ([c6914f7](https://github.com/marcel-breuer/metricove/commit/c6914f75f97ed6846cc21e2b8be443019182adc4))

## [0.5.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.4.0...metricove-v0.5.0) (2026-10-23)


### Features

* **i18n:** localize route headings and auto-merge releases ([47aa17c](https://github.com/marcel-breuer/metricove/commit/47aa17c4822143f938e61d2402a78888358119cb))
* **i18n:** translate all web route copy ([d5cf183](https://github.com/marcel-breuer/metricove/commit/d5cf1833e8348edb2b3a3b87161509d9c1b294ba))
* **i18n:** translate all web route copy ([2c0e2aa](https://github.com/marcel-breuer/metricove/commit/2c0e2aac7a2fb0229cd9d170434a28424eeba7f2))


### Bug Fixes

* **release:** merge release PRs after checks pass ([4da802a](https://github.com/marcel-breuer/metricove/commit/4da802ad13ba39ebe550b88a1d0ddc8d910e49b9))
* **release:** merge release PRs after checks pass ([d17753f](https://github.com/marcel-breuer/metricove/commit/d17753f1b100d0c37d0e51afa75c356d551a1125))

## [0.4.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.3.0...metricove-v0.4.0) (2026-10-22)


### Features

* **ai:** make assistant a permission-aware core feature ([#103](https://github.com/marcel-breuer/metricove/issues/103)) ([2317766](https://github.com/marcel-breuer/metricove/commit/23177662824855365d842990cee6107b4a1e6960))
* **ai:** make assistant a permission-aware core feature ([#103](https://github.com/marcel-breuer/metricove/issues/103)) ([acf5182](https://github.com/marcel-breuer/metricove/commit/acf51826e59150bbe2d07e6f2ca78ce0b5f29625))
* **i18n:** add user locale preferences and MCP docs ([567fb1a](https://github.com/marcel-breuer/metricove/commit/567fb1ab9623952e4b8ff3209207d2095961fb62))
* **i18n:** add user locale preferences and MCP docs ([567fb1a](https://github.com/marcel-breuer/metricove/commit/567fb1ab9623952e4b8ff3209207d2095961fb62))
* **i18n:** add user locale preferences and MCP docs ([6245561](https://github.com/marcel-breuer/metricove/commit/6245561bf2451cf3c218a0e1fb7fee0aa412f493))
* **profile:** allow members to change their password ([#104](https://github.com/marcel-breuer/metricove/issues/104)) ([99536c5](https://github.com/marcel-breuer/metricove/commit/99536c5cb483b8d7f449f2b9fbcd9f9fa668bb13))
* **profile:** allow members to change their password ([#104](https://github.com/marcel-breuer/metricove/issues/104)) ([e00250d](https://github.com/marcel-breuer/metricove/commit/e00250d0402917d28e7cacc5d3062c6b25c75491))
* **provider:** add Claude, Gemini and OpenRouter ([#109](https://github.com/marcel-breuer/metricove/issues/109)) ([88cb555](https://github.com/marcel-breuer/metricove/commit/88cb555fca6e4304b06990780befeba6ac7b88eb))
* **provider:** add selectable providers ([#109](https://github.com/marcel-breuer/metricove/issues/109)) ([cae97d7](https://github.com/marcel-breuer/metricove/commit/cae97d7c199c53d69f78fab4347855232e5505a0))
* **search:** add household search from header ([#107](https://github.com/marcel-breuer/metricove/issues/107)) ([f0ba911](https://github.com/marcel-breuer/metricove/commit/f0ba91109b49fd060b91b932e9b61aa43d50c04f))
* **search:** replace Quick Add with household search ([#107](https://github.com/marcel-breuer/metricove/issues/107)) ([1186815](https://github.com/marcel-breuer/metricove/commit/118681579361fbb32871d3f80d3f06e9f32cc0f2))
* **web:** add bulk module management toggle ([b51db02](https://github.com/marcel-breuer/metricove/commit/b51db02a4d79800daa3d02bc5c352a778a733a52))
* **web:** add bulk module toggle ([#99](https://github.com/marcel-breuer/metricove/issues/99)) ([b7d0c31](https://github.com/marcel-breuer/metricove/commit/b7d0c3185878dc95fe840704604f571e16aa950e))


### Bug Fixes

* **ai:** satisfy settings configuration analysis ([#103](https://github.com/marcel-breuer/metricove/issues/103)) ([d7d5867](https://github.com/marcel-breuer/metricove/commit/d7d58674855c4abddc85fd9545f2eae898f0b83a))
* **ci:** resolve frontend typing and PHP formatting ([446effe](https://github.com/marcel-breuer/metricove/commit/446effe3a2b2e81b6127337e4dd19e082434ff0b))
* **coolify:** allow runtime-only secrets during compose build ([750bcb2](https://github.com/marcel-breuer/metricove/commit/750bcb29a34537e418401a76b5fa12ed72808d1f))
* **coolify:** allow runtime-only secrets during Compose build ([3e59191](https://github.com/marcel-breuer/metricove/commit/3e59191eaa66aa13b0b6fc7db046a5fea89856ad))
* **profile:** key password limiter by authenticated member ([#104](https://github.com/marcel-breuer/metricove/issues/104)) ([d3f0660](https://github.com/marcel-breuer/metricove/commit/d3f06603eb2cef7a069d9ca077ae09de8b471d09))
* **provider:** correct tool argument validation ([#109](https://github.com/marcel-breuer/metricove/issues/109)) ([6e5405f](https://github.com/marcel-breuer/metricove/commit/6e5405f49f39c1adcf8c64b5829e4a6eb2b0d3bb))
* **web:** add accessible registration guidance ([f5e865a](https://github.com/marcel-breuer/metricove/commit/f5e865aaf89a3828620eaf1d872676c9a250f6e4))
* **web:** link registration form guidance ([#101](https://github.com/marcel-breuer/metricove/issues/101)) ([7a8446d](https://github.com/marcel-breuer/metricove/commit/7a8446d10aab34dc1c2c951c7e66f621ef540ad0))


### Documentation

* **config:** clarify SMTP placeholders ([#111](https://github.com/marcel-breuer/metricove/issues/111)) ([c0d4ef7](https://github.com/marcel-breuer/metricove/commit/c0d4ef7b0f0652d394d2a4e9dd2c0bca9d52f996))
* **config:** clarify SMTP placeholders ([#111](https://github.com/marcel-breuer/metricove/issues/111)) ([9271150](https://github.com/marcel-breuer/metricove/commit/92711503e98e996fc673de56cf7809d6d332f59c))
* **config:** explain SMTP host reachability ([#111](https://github.com/marcel-breuer/metricove/issues/111)) ([6e23684](https://github.com/marcel-breuer/metricove/commit/6e23684de8dc211015fded9e0c44b64f72212812))

## [0.3.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.2.1...metricove-v0.3.0) (2026-10-21)


### Features

* add Docker Compose runtime ([5799516](https://github.com/marcel-breuer/metricove/commit/5799516dc1299058acfb03b83df3d68f4e09f71e))
* add module-wide grants and theme preferences ([d71814b](https://github.com/marcel-breuer/metricove/commit/d71814b8227a0652b937c980e2ff3c9170a6afe0))
* add per-member module permissions and record privacy ([387f360](https://github.com/marcel-breuer/metricove/commit/387f360f89f79d7af3f71a9607e8b444a9d31852))
* add production Docker Compose runtime ([62bcf61](https://github.com/marcel-breuer/metricove/commit/62bcf61533c5c9a64f98d148c19fb262081971b2))
* **ai:** add authenticated owner-scoped context CRUD ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([07549e2](https://github.com/marcel-breuer/metricove/commit/07549e2a00b4d803073cd1dd832b6142e2fc99de))
* **ai:** add context entry model ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([31de15c](https://github.com/marcel-breuer/metricove/commit/31de15cdfdbfd87b811b0dd2c05dd806b2f14eb8))
* **ai:** add permission-aware read-only assistant ([1095088](https://github.com/marcel-breuer/metricove/commit/1095088ce8f9231f7fec4a85af6ea146d4c1c403))
* **ai:** add persistent private context ([5e1533a](https://github.com/marcel-breuer/metricove/commit/5e1533ada8aa7b9439d502f38d08c01e4c45ce3d))
* **ai:** add private persistent AI context ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([7a7ea18](https://github.com/marcel-breuer/metricove/commit/7a7ea1849dd7f9ad6e238b8733c18423edb37890))
* **ai:** add scoped MCP access ([16bd4c5](https://github.com/marcel-breuer/metricove/commit/16bd4c504a13c8d35f616ae8f5332ae1099d92f6))
* **ai:** add user-scoped persistent context storage ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([7ccda91](https://github.com/marcel-breuer/metricove/commit/7ccda915a52d542525f4a2f54d6259f48aa9db44))
* **ai:** wire persistent context into API and assistant ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([5ccd0df](https://github.com/marcel-breuer/metricove/commit/5ccd0dfed16456370994a6cf0d63b03863935416))
* **ai:** wire persistent context into API and assistant ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([06a7f86](https://github.com/marcel-breuer/metricove/commit/06a7f866b76caa7cb6685f3f24b92a972098d672))
* **analytics:** add private cross-module dashboards ([cc6bf75](https://github.com/marcel-breuer/metricove/commit/cc6bf75a7f9dfcbdab33bff841f3bd94ceb69b94))
* **analytics:** add private cross-module dashboards ([65987d2](https://github.com/marcel-breuer/metricove/commit/65987d21b192065881f8018afc29eb84117b33d3))
* bootstrap Laravel API and SvelteKit web app ([272d010](https://github.com/marcel-breuer/metricove/commit/272d010bdff06c3a75ce258c3a38c146bc46fd8c))
* bootstrap Laravel API and SvelteKit web app ([79b7eb9](https://github.com/marcel-breuer/metricove/commit/79b7eb9acbf1bfbb08d8c67dd8cdd0bbcd3d10a2))
* bootstrap Laravel API and SvelteKit web app ([#30](https://github.com/marcel-breuer/metricove/issues/30)) ([272d010](https://github.com/marcel-breuer/metricove/commit/272d010bdff06c3a75ce258c3a38c146bc46fd8c))
* **core:** add admin email invitations ([2da9204](https://github.com/marcel-breuer/metricove/commit/2da920407122957d260e062948ca5490f8c0fe42))
* **core:** add admin email invitations ([#7](https://github.com/marcel-breuer/metricove/issues/7)) ([83ef207](https://github.com/marcel-breuer/metricove/commit/83ef20771f6e193cd661b8017510d89c5b0fb2a6))
* **core:** add atomic first-run setup ([#5](https://github.com/marcel-breuer/metricove/issues/5)) ([edb31d8](https://github.com/marcel-breuer/metricove/commit/edb31d80ecbc74f13282ac2b0c419ac58f397347))
* **core:** add atomic first-run setup ([#5](https://github.com/marcel-breuer/metricove/issues/5)) ([a0761c3](https://github.com/marcel-breuer/metricove/commit/a0761c32379b69fdddd9bf5e4a9b4d712cb97258))
* **core:** add module registry and activation controls ([c07d23c](https://github.com/marcel-breuer/metricove/commit/c07d23c9c57b3e2a1c557415206180bfa785d2a4))
* **core:** add per-member module permissions and record privacy ([5dc9def](https://github.com/marcel-breuer/metricove/commit/5dc9def0ef80727bea9effaa20f17f915192c072)), closes [#10](https://github.com/marcel-breuer/metricove/issues/10)
* **core:** add session auth and member profiles ([533a8b4](https://github.com/marcel-breuer/metricove/commit/533a8b4c911f253581ff41c54a1320c26c4816bd))
* **core:** add session authentication, profiles and password recovery ([798f5bf](https://github.com/marcel-breuer/metricove/commit/798f5bf8211b078645955326783d4dc2ce62f15e))
* **core:** protect last active administrator ([#8](https://github.com/marcel-breuer/metricove/issues/8)) ([8336f24](https://github.com/marcel-breuer/metricove/commit/8336f24a50f6cefa0800362c33fd09c78bb0cbed))
* **finance:** add transactions and monthly budgets ([b434a70](https://github.com/marcel-breuer/metricove/commit/b434a7045e169a8eb3be32c669fd75d2c3bda77c))
* format measurements by display unit ([bc76d73](https://github.com/marcel-breuer/metricove/commit/bc76d73d95e3ad4a5a5ccf37264049fcdbeb6b37))
* **import:** add mapped CSV flows and local OCR ([d7ea9a5](https://github.com/marcel-breuer/metricove/commit/d7ea9a5ebaf1b3305c6c1f82fb06590f71d9671e))
* **import:** mapped CSV flows and local OCR ([9c2e8cf](https://github.com/marcel-breuer/metricove/commit/9c2e8cf4960145985e778a68668574d09fe4f58f))
* **mcp:** support non-expiring external tokens ([ec3505d](https://github.com/marcel-breuer/metricove/commit/ec3505d493d8980242a7dc5246dd2b0793210afe))
* **mcp:** support non-expiring external tokens ([83dff38](https://github.com/marcel-breuer/metricove/commit/83dff3835ef9229964f84b5ee75ac51db9427151)), closes [#71](https://github.com/marcel-breuer/metricove/issues/71)
* **meal-planning:** add editable weekly meal plans ([f4bf13e](https://github.com/marcel-breuer/metricove/commit/f4bf13e523167f7563db76abeb4707ecaef84f0b))
* **ops:** add backup/restore and privacy hardening ([b34364f](https://github.com/marcel-breuer/metricove/commit/b34364f063d551508053449376c046dd22c3de70))
* **ops:** add verified backup and restore workflow ([34971f1](https://github.com/marcel-breuer/metricove/commit/34971f16a88dd271f6ee6fb325808d0e6a0f4191))
* **pantry:** track household stock and best-before dates ([db53d33](https://github.com/marcel-breuer/metricove/commit/db53d33de1ebb10aacd755ec823b7b4e9af73153))
* **recipes:** manage private and household recipes ([9358e59](https://github.com/marcel-breuer/metricove/commit/9358e59fb36d6a15bf248250cc24a3a41817b295))
* **release:** automate semantic version releases ([#75](https://github.com/marcel-breuer/metricove/issues/75)) ([9328cd8](https://github.com/marcel-breuer/metricove/commit/9328cd82f6f08fce3fb4022e0b3bcdd917c1faed))
* **release:** automate SemVer releases ([c414311](https://github.com/marcel-breuer/metricove/commit/c41431160e18174ad3f92a6829e0181d9a3ee625))
* **release:** publish immutable multi-arch images ([c18df99](https://github.com/marcel-breuer/metricove/commit/c18df9902530b1f505c322a027c7d88175154b17))
* **release:** publish immutable multi-arch images ([#53](https://github.com/marcel-breuer/metricove/issues/53)) ([8895fbb](https://github.com/marcel-breuer/metricove/commit/8895fbb23b2ed76c4e98aab811edaab41c4b833d)), closes [#26](https://github.com/marcel-breuer/metricove/issues/26)
* **release:** validate conventional release metadata ([9fc48ae](https://github.com/marcel-breuer/metricove/commit/9fc48ae261294b258618d556dcdb8022ef27f739))
* **shopping:** add collaborative household shopping lists ([550a868](https://github.com/marcel-breuer/metricove/commit/550a8687ef4d9b7136087341a0e9923d0e5692fa))
* **shopping:** add opt-in meal plan suggestions ([#20](https://github.com/marcel-breuer/metricove/issues/20)) ([7ef05ef](https://github.com/marcel-breuer/metricove/commit/7ef05efbfd55f25ae5801dd37cbd2b4fc8b9bd84))
* **shopping:** add opt-in meal plan suggestions ([#20](https://github.com/marcel-breuer/metricove/issues/20)) ([10532ea](https://github.com/marcel-breuer/metricove/commit/10532eaafbcf9a156de35523885597fd37d61d7e))
* **tracking:** add custom trackers and measurement history ([5dec81b](https://github.com/marcel-breuer/metricove/commit/5dec81b45c67de8a2b43d811d589a7e9fc83a303))
* **tracking:** custom trackers and measurement history ([#39](https://github.com/marcel-breuer/metricove/issues/39)) ([cb85570](https://github.com/marcel-breuer/metricove/commit/cb85570defbf32bba0ce96f148b3e24cb2550c7e)), closes [#12](https://github.com/marcel-breuer/metricove/issues/12)
* **ui:** unify module grants, measurement formatting, and themes ([64ebbe5](https://github.com/marcel-breuer/metricove/commit/64ebbe5d6c146c8c1067aa4b250e0f59fc0b2296))
* **utilities:** add meter readings and usage trends ([220c58c](https://github.com/marcel-breuer/metricove/commit/220c58ce2d9061d6b30ea6de2b26e07272b118a1)), closes [#13](https://github.com/marcel-breuer/metricove/issues/13)
* **utilities:** add meter readings and usage trends ([0764c71](https://github.com/marcel-breuer/metricove/commit/0764c71c66580a397b5f838f08828c6f49c0d983))
* **vehicles:** add fleet and operating records ([e07b1c0](https://github.com/marcel-breuer/metricove/commit/e07b1c00bfd82dcdfa7c69da4327bf0b8662174c)), closes [#14](https://github.com/marcel-breuer/metricove/issues/14)
* **vehicles:** add fleet and operating records ([f9c75fe](https://github.com/marcel-breuer/metricove/commit/f9c75fef9a73dac1c51c31392e4807c0d0459b40))
* **web:** add permission-aware responsive app shell ([ad34b3d](https://github.com/marcel-breuer/metricove/commit/ad34b3df768cf0a3d79278309cd16fcabcb3fdda)), closes [#11](https://github.com/marcel-breuer/metricove/issues/11)
* **web:** align first-admin setup with sign-in ([72f5dca](https://github.com/marcel-breuer/metricove/commit/72f5dca7586dfdfa24804b4f070c1516c3cadec7))
* **web:** align first-admin setup with sign-in ([fb7a5de](https://github.com/marcel-breuer/metricove/commit/fb7a5de082dd5e777570c475beeb56c8b834669e))
* **web:** guide new admins to household features ([3aec22f](https://github.com/marcel-breuer/metricove/commit/3aec22ff266696065108fbdf87fc902ebd536741))
* **web:** guide new admins to household features ([f30b65e](https://github.com/marcel-breuer/metricove/commit/f30b65e645e31299d93ccf33792fd68627c206ea))
* **web:** improve login screen usability ([#64](https://github.com/marcel-breuer/metricove/issues/64)) ([05a92f4](https://github.com/marcel-breuer/metricove/commit/05a92f4f1de610e1585e80576d38460a3c81b242)), closes [#63](https://github.com/marcel-breuer/metricove/issues/63)
* **web:** polish login screen ([#63](https://github.com/marcel-breuer/metricove/issues/63)) ([b461e8f](https://github.com/marcel-breuer/metricove/commit/b461e8f5d82b461057886bd49fc0286678bdc612))


### Bug Fixes

* **ai:** keep saved context outside system prompt ([87faf79](https://github.com/marcel-breuer/metricove/commit/87faf799b29c20ae301f1a475ac08e309cce4fbf))
* **api:** preserve initial setup when seeding ([f182e1c](https://github.com/marcel-breuer/metricove/commit/f182e1c4d556c51bbabbbd9397230cb76e605937))
* **api:** preserve initial setup when seeding ([3a91396](https://github.com/marcel-breuer/metricove/commit/3a91396f3d0ecf3cb5f11982b08cc02eed8bfe3c))
* **ci:** pass compose timeout to down command ([a6e7706](https://github.com/marcel-breuer/metricove/commit/a6e770695a3ac285bd2d830b23c04eefd30f793e))
* **compose:** avoid pulling local API image in Coolify ([decf2e7](https://github.com/marcel-breuer/metricove/commit/decf2e7b53c5af07124d379e28e4295e0028662c))
* **compose:** mark runtime API image consumers buildable ([29499d5](https://github.com/marcel-breuer/metricove/commit/29499d564dc6e8036d478384f4b5aae0798854ac))
* **compose:** serialize app storage initialization ([5a7915e](https://github.com/marcel-breuer/metricove/commit/5a7915e95e690cc11f66afe1dc9b98ba6eeee7f1))
* **compose:** serialize app storage initialization ([7c36389](https://github.com/marcel-breuer/metricove/commit/7c36389008be3ab552b5b6d3bde6d2f87bfd9090))
* **dependabot:** align paths and weekly review schedule ([cacb338](https://github.com/marcel-breuer/metricove/commit/cacb33812aa6ff6bfa3c45fb2bdff4b7794cb779))
* **dependabot:** move pull request limit to group ([875f824](https://github.com/marcel-breuer/metricove/commit/875f824de81cde21ff45bc9ff16e593893795ccb))
* **deps:** keep PostgreSQL 17 for volume compatibility ([3ee4c05](https://github.com/marcel-breuer/metricove/commit/3ee4c05120d16ed1adbb27cc0318632172f080d6))
* **deps:** retain TypeScript 6 for Svelte toolchain ([4b47169](https://github.com/marcel-breuer/metricove/commit/4b471690cc1da5537bf97159959b248ac7be9051))
* **docker:** pass AI context retention setting ([02973c7](https://github.com/marcel-breuer/metricove/commit/02973c7462568ab6f76d50ef495abd3260ab9618))
* ignore incompatible TypeScript major updates ([56569aa](https://github.com/marcel-breuer/metricove/commit/56569aac75e1666ff46c27224488a95a1f2e168e))
* **ops:** refresh gateway after recovery ([b5ca7c4](https://github.com/marcel-breuer/metricove/commit/b5ca7c467198902a71927b8cec490a408c4880db))
* patch critical PHP security vulnerabilities ([a56a64d](https://github.com/marcel-breuer/metricove/commit/a56a64d5689899ea71f6bee9aea3369c7d865f08))
* patch critical PHP security vulnerabilities ([36f7e7a](https://github.com/marcel-breuer/metricove/commit/36f7e7aabe8be502b023db8c13bebfa7f127cfd5))
* prevent incompatible TypeScript major updates ([0cd390c](https://github.com/marcel-breuer/metricove/commit/0cd390c0b0561897a417527a1e5188da2c81da96))
* **release:** allow Release Please to tag merged releases ([081b2f7](https://github.com/marcel-breuer/metricove/commit/081b2f7a92381ab8b5831f495774e9bdf02a61d7))
* **release:** allow Release Please to tag merged releases ([1cccec7](https://github.com/marcel-breuer/metricove/commit/1cccec7c9ff0c5c3a53e145d484f084704e64a78))
* **release:** use configured workflow token ([9dc1274](https://github.com/marcel-breuer/metricove/commit/9dc1274f72307cdb8283314e9ddc9e2c015bb8f1))
* **release:** use configured workflow token ([#83](https://github.com/marcel-breuer/metricove/issues/83)) ([0cae5c6](https://github.com/marcel-breuer/metricove/commit/0cae5c6b67769a2a98a1a1faaa846f47540acf85))
* restore Composer lockfile blob ([863325e](https://github.com/marcel-breuer/metricove/commit/863325e1af4430a922104046c9928aa36a7c8f1e))
* **test:** serialize Compose storage initialization ([ca4ba03](https://github.com/marcel-breuer/metricove/commit/ca4ba0392190e4c5b297719bea02cc9894f569ff))
* **tracking:** preserve local measurement timestamps ([63db709](https://github.com/marcel-breuer/metricove/commit/63db7092867bdccc7a02f6a1790ebf06edd7f7c2))
* **ui:** format displayed numbers by unit ([79ba09b](https://github.com/marcel-breuer/metricove/commit/79ba09b7b3d86e813725abca803103162fb795d3))
* **ui:** format numeric values consistently ([4469219](https://github.com/marcel-breuer/metricove/commit/4469219374723b7c200d52736f037a2e5224337e))
* use floating PHP 8.5 image tags ([907a019](https://github.com/marcel-breuer/metricove/commit/907a0191b2ea8717ef1f260a5bc18906766c15f9))
* use released PHP security image tags ([265c786](https://github.com/marcel-breuer/metricove/commit/265c786100635904d05d61ce1ea82b7a475aaf43))
* **web:** redirect signed-out home visits to sign-in ([1941dd9](https://github.com/marcel-breuer/metricove/commit/1941dd99242124fa8b134560d85e01d7d4d4260d))
* **web:** redirect signed-out home visits to sign-in ([e61f8c9](https://github.com/marcel-breuer/metricove/commit/e61f8c945ba2bdcb116ae3a13a5fac087f19923f))

## [0.2.1](https://github.com/marcel-breuer/metricove/compare/metricove-v0.2.0...metricove-v0.2.1) (2026-10-21)


### Bug Fixes

* **compose:** serialize app storage initialization ([5a7915e](https://github.com/marcel-breuer/metricove/commit/5a7915e95e690cc11f66afe1dc9b98ba6eeee7f1))
* **compose:** serialize app storage initialization ([7c36389](https://github.com/marcel-breuer/metricove/commit/7c36389008be3ab552b5b6d3bde6d2f87bfd9090))
* **release:** allow Release Please to tag merged releases ([081b2f7](https://github.com/marcel-breuer/metricove/commit/081b2f7a92381ab8b5831f495774e9bdf02a61d7))
* **release:** allow Release Please to tag merged releases ([1cccec7](https://github.com/marcel-breuer/metricove/commit/1cccec7c9ff0c5c3a53e145d484f084704e64a78))

## [0.2.0](https://github.com/marcel-breuer/metricove/compare/metricove-v0.1.0...metricove-v0.2.0) (2026-10-21)


### Features

* add Docker Compose runtime ([5799516](https://github.com/marcel-breuer/metricove/commit/5799516dc1299058acfb03b83df3d68f4e09f71e))
* add module-wide grants and theme preferences ([d71814b](https://github.com/marcel-breuer/metricove/commit/d71814b8227a0652b937c980e2ff3c9170a6afe0))
* add per-member module permissions and record privacy ([387f360](https://github.com/marcel-breuer/metricove/commit/387f360f89f79d7af3f71a9607e8b444a9d31852))
* add production Docker Compose runtime ([62bcf61](https://github.com/marcel-breuer/metricove/commit/62bcf61533c5c9a64f98d148c19fb262081971b2))
* **ai:** add authenticated owner-scoped context CRUD ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([07549e2](https://github.com/marcel-breuer/metricove/commit/07549e2a00b4d803073cd1dd832b6142e2fc99de))
* **ai:** add context entry model ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([31de15c](https://github.com/marcel-breuer/metricove/commit/31de15cdfdbfd87b811b0dd2c05dd806b2f14eb8))
* **ai:** add permission-aware read-only assistant ([1095088](https://github.com/marcel-breuer/metricove/commit/1095088ce8f9231f7fec4a85af6ea146d4c1c403))
* **ai:** add persistent private context ([5e1533a](https://github.com/marcel-breuer/metricove/commit/5e1533ada8aa7b9439d502f38d08c01e4c45ce3d))
* **ai:** add private persistent AI context ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([7a7ea18](https://github.com/marcel-breuer/metricove/commit/7a7ea1849dd7f9ad6e238b8733c18423edb37890))
* **ai:** add scoped MCP access ([16bd4c5](https://github.com/marcel-breuer/metricove/commit/16bd4c504a13c8d35f616ae8f5332ae1099d92f6))
* **ai:** add user-scoped persistent context storage ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([7ccda91](https://github.com/marcel-breuer/metricove/commit/7ccda915a52d542525f4a2f54d6259f48aa9db44))
* **ai:** wire persistent context into API and assistant ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([5ccd0df](https://github.com/marcel-breuer/metricove/commit/5ccd0dfed16456370994a6cf0d63b03863935416))
* **ai:** wire persistent context into API and assistant ([#56](https://github.com/marcel-breuer/metricove/issues/56)) ([06a7f86](https://github.com/marcel-breuer/metricove/commit/06a7f866b76caa7cb6685f3f24b92a972098d672))
* **analytics:** add private cross-module dashboards ([cc6bf75](https://github.com/marcel-breuer/metricove/commit/cc6bf75a7f9dfcbdab33bff841f3bd94ceb69b94))
* **analytics:** add private cross-module dashboards ([65987d2](https://github.com/marcel-breuer/metricove/commit/65987d21b192065881f8018afc29eb84117b33d3))
* bootstrap Laravel API and SvelteKit web app ([272d010](https://github.com/marcel-breuer/metricove/commit/272d010bdff06c3a75ce258c3a38c146bc46fd8c))
* bootstrap Laravel API and SvelteKit web app ([79b7eb9](https://github.com/marcel-breuer/metricove/commit/79b7eb9acbf1bfbb08d8c67dd8cdd0bbcd3d10a2))
* bootstrap Laravel API and SvelteKit web app ([#30](https://github.com/marcel-breuer/metricove/issues/30)) ([272d010](https://github.com/marcel-breuer/metricove/commit/272d010bdff06c3a75ce258c3a38c146bc46fd8c))
* **core:** add admin email invitations ([2da9204](https://github.com/marcel-breuer/metricove/commit/2da920407122957d260e062948ca5490f8c0fe42))
* **core:** add admin email invitations ([#7](https://github.com/marcel-breuer/metricove/issues/7)) ([83ef207](https://github.com/marcel-breuer/metricove/commit/83ef20771f6e193cd661b8017510d89c5b0fb2a6))
* **core:** add atomic first-run setup ([#5](https://github.com/marcel-breuer/metricove/issues/5)) ([edb31d8](https://github.com/marcel-breuer/metricove/commit/edb31d80ecbc74f13282ac2b0c419ac58f397347))
* **core:** add atomic first-run setup ([#5](https://github.com/marcel-breuer/metricove/issues/5)) ([a0761c3](https://github.com/marcel-breuer/metricove/commit/a0761c32379b69fdddd9bf5e4a9b4d712cb97258))
* **core:** add module registry and activation controls ([c07d23c](https://github.com/marcel-breuer/metricove/commit/c07d23c9c57b3e2a1c557415206180bfa785d2a4))
* **core:** add per-member module permissions and record privacy ([5dc9def](https://github.com/marcel-breuer/metricove/commit/5dc9def0ef80727bea9effaa20f17f915192c072)), closes [#10](https://github.com/marcel-breuer/metricove/issues/10)
* **core:** add session auth and member profiles ([533a8b4](https://github.com/marcel-breuer/metricove/commit/533a8b4c911f253581ff41c54a1320c26c4816bd))
* **core:** add session authentication, profiles and password recovery ([798f5bf](https://github.com/marcel-breuer/metricove/commit/798f5bf8211b078645955326783d4dc2ce62f15e))
* **core:** protect last active administrator ([#8](https://github.com/marcel-breuer/metricove/issues/8)) ([8336f24](https://github.com/marcel-breuer/metricove/commit/8336f24a50f6cefa0800362c33fd09c78bb0cbed))
* **finance:** add transactions and monthly budgets ([b434a70](https://github.com/marcel-breuer/metricove/commit/b434a7045e169a8eb3be32c669fd75d2c3bda77c))
* format measurements by display unit ([bc76d73](https://github.com/marcel-breuer/metricove/commit/bc76d73d95e3ad4a5a5ccf37264049fcdbeb6b37))
* **import:** add mapped CSV flows and local OCR ([d7ea9a5](https://github.com/marcel-breuer/metricove/commit/d7ea9a5ebaf1b3305c6c1f82fb06590f71d9671e))
* **import:** mapped CSV flows and local OCR ([9c2e8cf](https://github.com/marcel-breuer/metricove/commit/9c2e8cf4960145985e778a68668574d09fe4f58f))
* **mcp:** support non-expiring external tokens ([ec3505d](https://github.com/marcel-breuer/metricove/commit/ec3505d493d8980242a7dc5246dd2b0793210afe))
* **mcp:** support non-expiring external tokens ([83dff38](https://github.com/marcel-breuer/metricove/commit/83dff3835ef9229964f84b5ee75ac51db9427151)), closes [#71](https://github.com/marcel-breuer/metricove/issues/71)
* **meal-planning:** add editable weekly meal plans ([f4bf13e](https://github.com/marcel-breuer/metricove/commit/f4bf13e523167f7563db76abeb4707ecaef84f0b))
* **ops:** add backup/restore and privacy hardening ([b34364f](https://github.com/marcel-breuer/metricove/commit/b34364f063d551508053449376c046dd22c3de70))
* **ops:** add verified backup and restore workflow ([34971f1](https://github.com/marcel-breuer/metricove/commit/34971f16a88dd271f6ee6fb325808d0e6a0f4191))
* **pantry:** track household stock and best-before dates ([db53d33](https://github.com/marcel-breuer/metricove/commit/db53d33de1ebb10aacd755ec823b7b4e9af73153))
* **recipes:** manage private and household recipes ([9358e59](https://github.com/marcel-breuer/metricove/commit/9358e59fb36d6a15bf248250cc24a3a41817b295))
* **release:** automate semantic version releases ([#75](https://github.com/marcel-breuer/metricove/issues/75)) ([9328cd8](https://github.com/marcel-breuer/metricove/commit/9328cd82f6f08fce3fb4022e0b3bcdd917c1faed))
* **release:** automate SemVer releases ([c414311](https://github.com/marcel-breuer/metricove/commit/c41431160e18174ad3f92a6829e0181d9a3ee625))
* **release:** publish immutable multi-arch images ([c18df99](https://github.com/marcel-breuer/metricove/commit/c18df9902530b1f505c322a027c7d88175154b17))
* **release:** publish immutable multi-arch images ([#53](https://github.com/marcel-breuer/metricove/issues/53)) ([8895fbb](https://github.com/marcel-breuer/metricove/commit/8895fbb23b2ed76c4e98aab811edaab41c4b833d)), closes [#26](https://github.com/marcel-breuer/metricove/issues/26)
* **release:** validate conventional release metadata ([9fc48ae](https://github.com/marcel-breuer/metricove/commit/9fc48ae261294b258618d556dcdb8022ef27f739))
* **shopping:** add collaborative household shopping lists ([550a868](https://github.com/marcel-breuer/metricove/commit/550a8687ef4d9b7136087341a0e9923d0e5692fa))
* **shopping:** add opt-in meal plan suggestions ([#20](https://github.com/marcel-breuer/metricove/issues/20)) ([7ef05ef](https://github.com/marcel-breuer/metricove/commit/7ef05efbfd55f25ae5801dd37cbd2b4fc8b9bd84))
* **shopping:** add opt-in meal plan suggestions ([#20](https://github.com/marcel-breuer/metricove/issues/20)) ([10532ea](https://github.com/marcel-breuer/metricove/commit/10532eaafbcf9a156de35523885597fd37d61d7e))
* **tracking:** add custom trackers and measurement history ([5dec81b](https://github.com/marcel-breuer/metricove/commit/5dec81b45c67de8a2b43d811d589a7e9fc83a303))
* **tracking:** custom trackers and measurement history ([#39](https://github.com/marcel-breuer/metricove/issues/39)) ([cb85570](https://github.com/marcel-breuer/metricove/commit/cb85570defbf32bba0ce96f148b3e24cb2550c7e)), closes [#12](https://github.com/marcel-breuer/metricove/issues/12)
* **ui:** unify module grants, measurement formatting, and themes ([64ebbe5](https://github.com/marcel-breuer/metricove/commit/64ebbe5d6c146c8c1067aa4b250e0f59fc0b2296))
* **utilities:** add meter readings and usage trends ([220c58c](https://github.com/marcel-breuer/metricove/commit/220c58ce2d9061d6b30ea6de2b26e07272b118a1)), closes [#13](https://github.com/marcel-breuer/metricove/issues/13)
* **utilities:** add meter readings and usage trends ([0764c71](https://github.com/marcel-breuer/metricove/commit/0764c71c66580a397b5f838f08828c6f49c0d983))
* **vehicles:** add fleet and operating records ([e07b1c0](https://github.com/marcel-breuer/metricove/commit/e07b1c00bfd82dcdfa7c69da4327bf0b8662174c)), closes [#14](https://github.com/marcel-breuer/metricove/issues/14)
* **vehicles:** add fleet and operating records ([f9c75fe](https://github.com/marcel-breuer/metricove/commit/f9c75fef9a73dac1c51c31392e4807c0d0459b40))
* **web:** add permission-aware responsive app shell ([ad34b3d](https://github.com/marcel-breuer/metricove/commit/ad34b3df768cf0a3d79278309cd16fcabcb3fdda)), closes [#11](https://github.com/marcel-breuer/metricove/issues/11)
* **web:** align first-admin setup with sign-in ([72f5dca](https://github.com/marcel-breuer/metricove/commit/72f5dca7586dfdfa24804b4f070c1516c3cadec7))
* **web:** align first-admin setup with sign-in ([fb7a5de](https://github.com/marcel-breuer/metricove/commit/fb7a5de082dd5e777570c475beeb56c8b834669e))
* **web:** guide new admins to household features ([3aec22f](https://github.com/marcel-breuer/metricove/commit/3aec22ff266696065108fbdf87fc902ebd536741))
* **web:** guide new admins to household features ([f30b65e](https://github.com/marcel-breuer/metricove/commit/f30b65e645e31299d93ccf33792fd68627c206ea))
* **web:** improve login screen usability ([#64](https://github.com/marcel-breuer/metricove/issues/64)) ([05a92f4](https://github.com/marcel-breuer/metricove/commit/05a92f4f1de610e1585e80576d38460a3c81b242)), closes [#63](https://github.com/marcel-breuer/metricove/issues/63)
* **web:** polish login screen ([#63](https://github.com/marcel-breuer/metricove/issues/63)) ([b461e8f](https://github.com/marcel-breuer/metricove/commit/b461e8f5d82b461057886bd49fc0286678bdc612))


### Bug Fixes

* **ai:** keep saved context outside system prompt ([87faf79](https://github.com/marcel-breuer/metricove/commit/87faf799b29c20ae301f1a475ac08e309cce4fbf))
* **api:** preserve initial setup when seeding ([f182e1c](https://github.com/marcel-breuer/metricove/commit/f182e1c4d556c51bbabbbd9397230cb76e605937))
* **api:** preserve initial setup when seeding ([3a91396](https://github.com/marcel-breuer/metricove/commit/3a91396f3d0ecf3cb5f11982b08cc02eed8bfe3c))
* **ci:** pass compose timeout to down command ([a6e7706](https://github.com/marcel-breuer/metricove/commit/a6e770695a3ac285bd2d830b23c04eefd30f793e))
* **compose:** avoid pulling local API image in Coolify ([decf2e7](https://github.com/marcel-breuer/metricove/commit/decf2e7b53c5af07124d379e28e4295e0028662c))
* **compose:** mark runtime API image consumers buildable ([29499d5](https://github.com/marcel-breuer/metricove/commit/29499d564dc6e8036d478384f4b5aae0798854ac))
* **dependabot:** align paths and weekly review schedule ([cacb338](https://github.com/marcel-breuer/metricove/commit/cacb33812aa6ff6bfa3c45fb2bdff4b7794cb779))
* **dependabot:** move pull request limit to group ([875f824](https://github.com/marcel-breuer/metricove/commit/875f824de81cde21ff45bc9ff16e593893795ccb))
* **deps:** keep PostgreSQL 17 for volume compatibility ([3ee4c05](https://github.com/marcel-breuer/metricove/commit/3ee4c05120d16ed1adbb27cc0318632172f080d6))
* **deps:** retain TypeScript 6 for Svelte toolchain ([4b47169](https://github.com/marcel-breuer/metricove/commit/4b471690cc1da5537bf97159959b248ac7be9051))
* **docker:** pass AI context retention setting ([02973c7](https://github.com/marcel-breuer/metricove/commit/02973c7462568ab6f76d50ef495abd3260ab9618))
* ignore incompatible TypeScript major updates ([56569aa](https://github.com/marcel-breuer/metricove/commit/56569aac75e1666ff46c27224488a95a1f2e168e))
* **ops:** refresh gateway after recovery ([b5ca7c4](https://github.com/marcel-breuer/metricove/commit/b5ca7c467198902a71927b8cec490a408c4880db))
* patch critical PHP security vulnerabilities ([a56a64d](https://github.com/marcel-breuer/metricove/commit/a56a64d5689899ea71f6bee9aea3369c7d865f08))
* patch critical PHP security vulnerabilities ([36f7e7a](https://github.com/marcel-breuer/metricove/commit/36f7e7aabe8be502b023db8c13bebfa7f127cfd5))
* prevent incompatible TypeScript major updates ([0cd390c](https://github.com/marcel-breuer/metricove/commit/0cd390c0b0561897a417527a1e5188da2c81da96))
* **release:** use configured workflow token ([9dc1274](https://github.com/marcel-breuer/metricove/commit/9dc1274f72307cdb8283314e9ddc9e2c015bb8f1))
* **release:** use configured workflow token ([#83](https://github.com/marcel-breuer/metricove/issues/83)) ([0cae5c6](https://github.com/marcel-breuer/metricove/commit/0cae5c6b67769a2a98a1a1faaa846f47540acf85))
* restore Composer lockfile blob ([863325e](https://github.com/marcel-breuer/metricove/commit/863325e1af4430a922104046c9928aa36a7c8f1e))
* **test:** serialize Compose storage initialization ([ca4ba03](https://github.com/marcel-breuer/metricove/commit/ca4ba0392190e4c5b297719bea02cc9894f569ff))
* **tracking:** preserve local measurement timestamps ([63db709](https://github.com/marcel-breuer/metricove/commit/63db7092867bdccc7a02f6a1790ebf06edd7f7c2))
* **ui:** format displayed numbers by unit ([79ba09b](https://github.com/marcel-breuer/metricove/commit/79ba09b7b3d86e813725abca803103162fb795d3))
* **ui:** format numeric values consistently ([4469219](https://github.com/marcel-breuer/metricove/commit/4469219374723b7c200d52736f037a2e5224337e))
* use floating PHP 8.5 image tags ([907a019](https://github.com/marcel-breuer/metricove/commit/907a0191b2ea8717ef1f260a5bc18906766c15f9))
* use released PHP security image tags ([265c786](https://github.com/marcel-breuer/metricove/commit/265c786100635904d05d61ce1ea82b7a475aaf43))
* **web:** redirect signed-out home visits to sign-in ([1941dd9](https://github.com/marcel-breuer/metricove/commit/1941dd99242124fa8b134560d85e01d7d4d4260d))
* **web:** redirect signed-out home visits to sign-in ([e61f8c9](https://github.com/marcel-breuer/metricove/commit/e61f8c945ba2bdcb116ae3a13a5fac087f19923f))

## [Unreleased]
- Initialize repository documentation, license, modular architecture guidance and contribution policies.
