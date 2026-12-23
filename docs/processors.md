# Available Processors

EasyAudit includes **37 static analysis processors** for Magento 2 codebases. Each processor outputs findings with appropriate severity levels (`error`, `warning`, or `note`) and provides actionable recommendations.

## Summary

| Processor | Category | Severity | Rules | Description |
|-----------|----------|----------|-------|-------------|
| [AroundPlugins](#aroundplugins) | DI | Warning/Note | 4 | Around plugins convertible to before/after or overrides |
| [SameModulePlugins](#samemoduleplugins) | DI | Warning | 1 | Plugins targeting classes in the same module |
| [MagentoFrameworkPlugin](#magentoframeworkplugin) | DI | Warning/Error | 1 | Plugins on Magento Framework classes |
| [NoProxyInCommands](#noproxyincommands) | DI | Warning | 1 | Console commands without proxy for heavy deps |
| [Preferences](#preferences) | DI | Error | 1 | Multiple preferences for the same interface |
| [ProxyForHeavyClasses](#proxyforheavyclasses) | DI | Warning | 1 | Heavy classes injected without proxies |
| [DiAreaScope](#diareascope) | DI | Note | 1 | Plugins/preferences in global di.xml for area-specific classes |
| [SpecificClassInjection](#specificclassinjection) | DI | Error/Warning/Note | 8 | Concrete class injection instead of interfaces/factories |
| [HardWrittenSQL](#hardwrittensql) | Code Quality | Error/Warning | 5 | Raw SQL queries in PHP code |
| [UseOfObjectManager](#useofobjectmanager) | Code Quality | Error/Note | 2 | Direct ObjectManager usage |
| [UseOfRegistry](#useofregistry) | Code Quality | Warning | 1 | Deprecated Registry usage |
| [PaymentInterfaceUseAudit](#paymentinterfaceuseaudit) | Code Quality | Error | 1 | Deprecated payment method implementations |
| [Cacheable](#cacheable) | Templates | Error/Note | 1 | Blocks with `cacheable="false"` in layout XML |
| [AdvancedBlockVsViewModel](#advancedblockvsviewmodel) | Templates | Warning/Note | 2 | `$this` usage and data processing in phtml |
| [Helpers](#helpers) | Templates | Warning | 2 | Deprecated Helper patterns |
| [InlineStyles](#inlinestyles) | Templates | Low/Medium | 2 | Inline `style` attributes and `<style>` blocks in phtml |
| [DeprecatedEscaperUsage](#deprecatedescaperusage) | Templates | Warning/Error | 1 | Deprecated escape methods on $block/$this |
| [UnescapedOutput](#unescapedoutput) | Templates | Error/Note | 1 | Values printed in phtml templates without escaping |
| [CollectionInLoop](#collectioninloop) | Performance | Warning | 1 | N+1 queries: model/repository loading inside loops |
| [CountOnCollection](#countoncollection) | Performance | Warning | 1 | count() on collections instead of getSize() |
| [HighFrequencyObserver](#highfrequencyobserver) | Performance | Note | 1 | Observers on events dispatched on every request or many times per request |
| [MissingForeignKey](#missingforeignkey) | Architecture | Note | 1 | `*_id` columns of db_schema.xml without a foreign key |
| [SaveInLoop](#saveinloop) | Performance | Warning | 1 | save() inside a loop in a storefront controller |
| [BlockViewModelRatio](#blockviewmodelratio) | Architecture | Note | 1 | High block-to-viewmodel ratio per module |
| [UnusedModules](#unusedmodules) | Architecture | Note | 1 | Modules present but disabled in config.php |
| [AnonymousApiExposure](#anonymousapiexposure) | Security | Critical to Low | 4 | Web API routes open to anonymous callers |
| [WebapiSelfScope](#webapiselfscope) | Security | High/Medium | 2 | Customer routes not bound to the caller |
| [GetWriteAntipattern](#getwriteantipattern) | Security | High | 1 | HTTP verb that does not match the service method |
| [BrokenAcl](#brokenacl) | Security | Error | 1 | References to an ACL resource that does not exist |
| [AdminActionAcl](#adminactionacl) | Security | High/Medium | 3 | Admin controllers every admin account can call |
| [AdminGridAcl](#admingridacl) | Security | Medium | 1 | Admin grids every admin account can read |
| [CsrfExposure](#csrfexposure) | Security | Medium/Low | 4 | Actions another site can trigger |
| [UntrustedRequestInput](#untrustedrequestinput) | Security | Critical to Medium | 4 | Request values used without a check |
| [GraphQlAuthorization](#graphqlauthorization) | Security | Critical to Medium | 4 | Resolvers that never look at the caller |

---

## Dependency Injection (DI) Analysis

### AroundPlugins
Classifies around plugins and detects deep plugin stacks.

- **Severity**: Warning / Note
- **Rules**:
  - `aroundToBeforePlugin` — Around plugin where all logic precedes `$proceed`. Can be converted to a lighter before plugin.
  - `aroundToAfterPlugin` — Around plugin where all logic follows `$proceed`. Can be converted to a lighter after plugin.
  - `overrideNotPlugin` — Around plugin that never calls `$proceed`, completely replacing the method. Should be a preference instead.
  - `deepPluginStack` — Multiple around plugins on the same method. Each wraps the next, multiplying overhead and making debugging difficult. The finding lists every di.xml declaration that participates in the stack (across `global` / `frontend` / `adminhtml` scopes) with its source line; in SARIF the result is emitted with one `physicalLocation` per plugin declaration so each location can be inspected independently.
- **Why it matters**: Around plugins wrap the entire call chain and add overhead on every invocation. Stacked around plugins compound this: benchmarks show wall-time increases over 13,000% and memory overhead exceeding 62,000% compared to equivalent before/after implementations.

### SameModulePlugins
Detects plugins targeting classes in the same module.

- **Severity**: Warning
- **Why it matters**: Plugins add interceptor overhead that is justified for cross-module extension. Within the same module, a preference or direct class modification is simpler, avoids that overhead, and is easier to trace during debugging.

### MagentoFrameworkPlugin
Detects plugins on Magento Framework classes.

- **Severity**: Warning; Error on widely inherited base classes (`AbstractModel`, `AbstractDb`, `AbstractCollection`, `DataObject`, `AbstractBlock`, `Template`, `Action`…), because every subclass inherits the plugin and gets its own interceptor
- **Why it matters**: Framework classes are instantiated on every request across all areas. An interceptor on any of them runs in the critical path unconditionally, increasing chain depth for the entire platform. Internal method signatures at this level can also change between minor releases.

### NoProxyInCommands
Detects console commands without proxy usage for heavy dependencies.

- **Severity**: Warning
- **Why it matters**: Every registered command is instantiated during CLI bootstrap, even for unrelated commands and all cron runs. Without proxies, all constructor dependencies are built eagerly, producing significant and unnecessary memory overhead on every CLI invocation.

### Preferences
Detects multiple preferences for the same interface/class across modules.

- **Severity**: Error
- **Rules**:
  - `duplicatePreferences` — Multiple di.xml preferences targeting the same interface or class. Only one wins at runtime, determined by module load order.
- **Why it matters**: Module load order is not guaranteed to be stable across environments. Adding, removing, or reordering any module can silently change the active implementation, creating non-deterministic behavior that is hard to reproduce and debug.

### ProxyForHeavyClasses
Detects heavy classes (Session, Collection, ResourceModel) injected without proxies.

- **Severity**: Warning
- **Rules**:
  - `noProxyUsedForHeavyClasses` — Heavy classes trigger database connections, configuration reads, or session initialization at construction time. Without a proxy, this cost is paid even when the dependency is never used.
- **Why it matters**: On widely instantiated parent classes, the cascading effect on memory and initialization time is substantial and entirely avoidable with proxies.
- **Every page**: when the reported class is a block class or an object argument (ViewModel) of a `default.xml` layout, the message says so and the metadata carries `everyPage: true`. The severity is already the highest one, so this is a priority hint, not a new level.
- **Not reported**: controllers and classes declared as a job `instance` in a `crontab.xml`. Both are instantiated only to run, so the dependency is always used. Console commands are not exempt (see NoProxyInCommands).

### DiAreaScope
Detects plugins and preferences in global `di.xml` that target area-specific classes.

- **Severity**: Note
- **Why it matters**: Global DI configuration is compiled and loaded for every request type. Area-specific interceptors declared globally inflate the DI graph and add objects to the instantiation surface of requests that have no use for them (e.g., frontend plugins loaded during cron or REST API calls).

### SpecificClassInjection
Detects concrete class injection where interfaces or factories should be used.

- **Severity**: Error / Warning / Note
- **Rules**:
  - `collectionMustUseFactory` (Error) — Collection injected directly instead of through its Factory. Causes eager instantiation and prevents fresh queries.
  - `repositoryMustUseInterface` (Error) — Repository typed to concrete class instead of its interface. Breaks DI preferences and prevents mocking.
  - `modelUseApiInterface` (Error) — Model injected as concrete class when an API data interface is available. Bypasses the data contract abstraction.
  - `noResourceModelInjection` (Warning) — Resource model injected directly. Couples business logic to the persistence layer, bypassing the repository pattern.
  - `statefulModelInjection` (Warning) — Class extending AbstractModel injected directly. Shared mutable state causes stale data and side effects.
  - `statefulBuilderInjection` (Note) — Stateful framework builder (`FilterBuilder`, `FilterGroupBuilder`, `SortOrderBuilder`) injected directly instead of through its factory. Couples unrelated operations through a shared mutable instance; framework convention is `*Factory` + `create()` per-method. `SearchCriteriaBuilder` is intentionally excluded.
  - `blockInjection` (Warning) — Block class injected into a constructor. A Block belongs to the layout and carries rendering state; injected through DI it is used as a helper. Move the shared logic to a ViewModel or a service.
  - `specificClassInjection` (Warning/Note) — Generic concrete class injection where an interface or factory would be more appropriate. When the injected class is part of the scanned code, the finding is graded by its `implements` clause: a service interface is named in the message (Warning); a class that declares no interface is a Note; a class implementing only a marker or generic interface (`ArgumentInterface`, `OptionSourceInterface`, `Option\ArrayInterface`) is not reported. Classes outside the scanned code under a `ViewModel` or `Source` namespace are not reported either; other unknown classes stay a Warning to verify manually.
- **Why it matters**: Concrete injection tightly couples dependent classes to specific implementations, reducing substitutability and making unit testing significantly harder. When concrete classes accumulate across a codebase, the cost of any refactoring increases.

---

## Code Quality

### HardWrittenSQL
Detects raw SQL queries in PHP code.

- **Severity**: Error / Warning
- **Rules**:
  - `hard-written-sql-select` (Error; Warning when the statement holds no variable other than table name lookups) — Raw SELECT queries bypass the data abstraction layer and make schema dependencies implicit. They are an SQL injection vector when a value is concatenated instead of bound; a query built only from constants and `getTableName()` results is not injectable but can still be a performance problem.
  - `hard-written-sql-delete` (Error) — Raw DELETE queries bypass the event system and referential integrity checks.
  - `hard-written-sql-insert` (Warning) — Raw INSERT queries bypass validation, event dispatch, and indexing triggers.
  - `hard-written-sql-update` (Warning) — Raw UPDATE queries bypass the event system and can silently overwrite data without triggering reindexing.
  - `hard-written-sql-join` (Note) — Raw JOIN queries hardcode table relationships and are fragile across schema changes.
- **Why it matters**: Raw SQL bypasses parameter binding, making it a direct SQL injection vector. It is also fragile across schema changes, incompatible with read/write connection splitting, and invisible to Magento's query profiling tools.

### UseOfObjectManager
Detects direct ObjectManager usage.

- **Severity**: Error / Note
- **Rules**:
  - `replaceObjectManager` (Error) — Direct `ObjectManager::getInstance()` or `$objectManager->get()/create()` calls. Hides dependencies from the DI graph and makes the class untestable.
  - `useless-object-manager-import` (Note) — ObjectManager imported but never used. Dead import that adds noise and may confuse developers.
- **Why it matters**: Direct ObjectManager usage bypasses constructor injection, proxy and preference configurations, and makes it impossible to trace the full dependency graph statically.
- **Constructor fallback**: for `$x ?? ObjectManager::getInstance()->get(X::class)` in a constructor, the message says whether the fallback is live (how many direct subclasses in the scanned code do not pass the argument to `parent::__construct()`) or dead there. The metadata carries `fallback: {parameter, subclasses, notPassing}`. Subclasses outside the scanned code cannot be counted.

### UseOfRegistry
Detects deprecated Registry usage.

- **Severity**: Warning
- **Rules**:
  - `use-of-registry` — Usage of the deprecated `\Magento\Framework\Registry` class. Global mutable store with no scoping or type safety.
- **Why it matters**: Registry creates hidden coupling between unrelated classes, makes execution order sensitive, and breaks test isolation. It was designed as a temporary compatibility bridge from Magento 1 and has no place in production code.

### PaymentInterfaceUseAudit
Detects deprecated payment method implementations.

- **Severity**: Error
- **Rules**:
  - `extensionOfAbstractMethod` — Payment methods extending the deprecated `\Magento\Payment\Model\Method\AbstractMethod`.
- **Why it matters**: AbstractMethod is officially deprecated by Adobe and scheduled for removal. A broken payment flow at upgrade time has immediate and severe business impact. Modern payment methods should use the command pool / gateway adapter pattern.

---

## Template/View Layer

### Cacheable
Detects blocks with `cacheable="false"` in layout XML.

- **Severity**: Error on layout handles served by Full Page Cache to every visitor (`default`, `catalog_*`, `catalogsearch_*`, `cms_*`); Note on other handles (private routes, AJAX handles), where the impact depends on whether the page is cached at all
- **Rules**:
  - `useCacheable` — A single `cacheable="false"` anywhere in the layout hierarchy disables Full Page Cache for the entire page, for every visitor.
- **Why it matters**: Every request hits the full application stack and database. At any meaningful traffic level, this is one of the most damaging performance anti-patterns in Magento 2, and it often goes unnoticed because the effect is global rather than localized to the block.

### AdvancedBlockVsViewModel
Detects `$this` usage and excessive data processing in phtml templates.

- **Severity**: Warning / Note
- **Rules**:
  - `thisToBlock` (Warning) — Template uses `$this` instead of `$block`. Unreliable because the rendering context is not guaranteed to be the Block itself.
  - `dataCrunchInPhtml` (Note) — Template makes excessive data retrieval calls through the Block. Logic should be moved to a ViewModel.
- **Why it matters**: Blocks that accumulate data retrieval logic become tightly coupled to the rendering pipeline, making them hard to unit test and encouraging further responsibility creep.

### Helpers
Detects deprecated Helper patterns.

- **Severity**: Warning
- **Rules**:
  - `extensionOfAbstractHelper` — Helper class extends `\Magento\Framework\App\Helper\AbstractHelper`. This pattern is deprecated in Magento 2.
  - Each helper finding carries its size: number of public methods, of constructor dependencies and of other scanned files that reference the class. Findings are listed worst first, so the catch-all helpers to split come at the top.
  - `helpersInsteadOfViewModels` — Template uses `$this->helper()` to retrieve a Helper. Should be replaced with a ViewModel.
- **Why it matters**: Helpers are instantiated at layout load time as part of the object graph, regardless of whether the template is rendered. They are nearly impossible to mock in unit tests due to their AbstractHelper dependency.

### InlineStyles
Detects inline `style=""` attributes and `<style>` blocks in phtml templates.

- **Severity**: Low / Medium
- **Rules**:
  - `inline-style-attribute` (Low) — Inline `style=""` attributes on HTML elements. Cannot be overridden by child themes.
  - `inline-style-block` (Medium) — Inline `<style>` blocks in templates. Bypass the LESS compilation pipeline.
- **Why it matters**: Inline styles bypass CSS merging/minification, violate Content Security Policy, break the standard Magento theming contract, and prevent proper stylesheet caching by the browser. Email and PDF templates are excluded.

### DeprecatedEscaperUsage
Detects deprecated escape method calls on `$block` or `$this` instead of `$escaper` in phtml templates.

- **Severity**: Warning (`$block->escapeHtml()`), Error (`$this->escapeHtml()`)
- **Why it matters**: Since Magento 2.3.5, `$escaper` is the supported service. Escape methods on `$block` or `$this` create a hard dependency on the Block instance and will break if the rendering context changes. Relying on the deprecated approach accumulates technical debt that will require migration before any major version upgrade.

---

### UnescapedOutput
Detects values printed in phtml templates without escaping.

- **Severity**: Error; Note for the translation of a plain literal
- **Rules**:
  - `magento.template.unescaped-output` — `<?= … ?>` or `<?php echo … ?>` whose expression is neither escaped nor marked as safe. Not reported: `escapeHtml()` / `escapeHtmlAttr()` / `escapeUrl()` / `escapeJs()` / `escapeCss()` calls, methods whose name contains `Html` (`getChildHtml()`, `toHtml()`…), `$secureRenderer` output, `/* @noEscape */`, numeric casts, `count()` and plain literals. `__('Text')` with a literal and no argument is a Note: its text comes from translation files, not from user data.
- **Why it matters**: A value printed as is ends up in the page as HTML. If it comes from a customer, an admin user, an import or an API, it can carry markup or script. Escaping at output is the only place where the context (HTML, attribute, URL, JavaScript) is known. The check looks at the expression only: it does not verify that the escaping method matches the context.

## Performance

### CollectionInLoop
Detects N+1 query patterns: model or repository loading inside loops.

- **Severity**: Warning
- **Why it matters**: Each iteration triggers a separate SQL query. On a list of 100 items, that means 100 database round-trips. Under concurrent traffic this leads to connection pool exhaustion, high database CPU, and degraded response times. N+1 queries scale linearly with dataset size, making them progressively worse as the catalog grows.

### CountOnCollection
Detects `count()` usage on Magento collections instead of `getSize()`.

- **Severity**: Warning
- **Why it matters**: `count($collection)` triggers a full `SELECT *` query, loading all matching records into PHP memory just to produce a single integer. `getSize()` issues a `COUNT(*)` query at the database level and returns only the integer. The performance difference is orders of magnitude on large datasets.

---

### HighFrequencyObserver
Lists observers registered in `events.xml` on high-frequency events.

- **Severity**: Note
- **Rules**:
  - `highFrequencyObserver` — Observer on an event dispatched on every request (`controller_action_predispatch`, `layout_generate_blocks_after`…), once per block rendered (`view_block_abstract_to_html_*`), or once per model or collection loaded (`model_load_after`, `core_collection_abstract_load_after`, any `*_load_before` / `*_load_after`). Disabled observers are not listed.
- **Why it matters**: The observer runs as many times as the event fires. This is an inventory to review, not a defect in itself: check that each observer returns early when it does not apply and does no query per call.

### SaveInLoop
Detects entity saves inside loops in storefront controllers.

- **Severity**: Warning
- **Rules**:
  - `magento.performance.save-in-loop` — `->save()` called inside a `foreach`, `for`, `while` or `do` loop, in a file under `Controller/` that is not under `Adminhtml/`.
- **Why it matters**: Each iteration writes to the database during a customer request, and a catalog save also triggers indexers and cache invalidation. The cost grows with the customer's data (cart lines, form rows). Only the direct case is detected: a save reached through another class is not.

## Architecture & Best Practices

### BlockViewModelRatio
Analyzes ratio of Block classes vs total PHP classes per module.

- **Severity**: Note
- **Rules**:
  - `blockViewModelRatio` — Module where Block classes exceed 50% of total PHP classes. Data preparation logic has accumulated in a layer coupled to rendering.
- **Why it matters**: Blocks are tied to layout XML and the rendering lifecycle. The higher the ratio, the harder the module becomes to test, refactor, and extend. Business logic buried in Blocks cannot be shared across API endpoints or CLI commands.

### UnusedModules
Detects modules present in codebase but disabled in `config.php`.

- **Severity**: Note
- **Rules**:
  - `unusedModules` — Modules disabled in `app/etc/config.php` that still exist on disk.
- **Why it matters**: Disabled modules remain indexed by the autoloader, can be re-enabled accidentally through `setup:upgrade`, and create confusion about what code is actually active. Over time they fall out of sync with the rest of the codebase, making re-enabling them risky.

---

### MissingForeignKey
Detects `db_schema.xml` columns that look like a reference to another table but have no foreign key.

- **Severity**: Note
- **Rules**:
  - `missingForeignKey` — Integer column named `*_id` that is neither the sole primary key column of its table nor the `column` of a `<constraint xsi:type="foreign">`. Not reported: non-integer columns, identity columns, and names that usually hold an external identifier (`increment_id`, `external_id`, `transaction_id`…).
- **Why it matters**: Without a foreign key, deleting the referenced row leaves orphans behind, and the relation is not documented in the schema. If the column holds an identifier from another system, there is nothing to reference and the note can be ignored.

---

## Security

These rules look at what a module exposes: REST and SOAP routes, GraphQL resolvers, controllers and ACL. They point at
code to review, not at proven flaws: a check done in another class, such as a masked cart id or a signed link, is not
always visible to a static analysis.

### Potential severity

Each rule has a score that crosses who can reach the code and what it lets them do. It answers one question: if the
review confirms the finding, how bad is it?

| Who can reach it | Changes data | Reads customer data | Anything else |
|------------------|--------------|---------------------|---------------|
| Anyone, without an account | Critical | High | Medium |
| Any logged-in customer | High | High | Medium |
| Any admin account, whatever its role | High | Medium | Low |
| Only through a victim's click | Medium | | Low |

The score is written in the SARIF report as `security-severity`, which GitHub Code Scanning uses to rank alerts
(critical above 9.0, high from 7.0, medium from 4.0). SARIF levels have no "critical": these findings are `error`.
Results are sorted worst first, and the console ends with a recap of the security rules in the same order.

### AnonymousApiExposure
Grades the `webapi.xml` routes with `resource ref="anonymous"`. The same declaration opens REST and SOAP.

- **Rules**:
  - `anonymousApiWrite` (critical, 9.1): the route changes data, judging by the service method name, then by the HTTP verb.
  - `anonymousApiSensitiveRead` (high, 7.5): the service handles customers, orders, carts, invoices, addresses, shipments, tokens or users.
  - `anonymousApiExposure` (medium, 5.3): any other anonymous route without a justifying XML comment within three lines above.
  - `anonymousApiDocumented` (low, 3.1): a route of the first two kinds with such a comment. A comment lowers the finding, it does not hide it.
- **How to fix**: Reference an ACL resource, or `self` with a forced `%customer_id%`. If the route must stay anonymous, identify its target with an unguessable value and explain it in a comment.

### WebapiSelfScope
Detects `webapi.xml` routes with `resource ref="self"` that force no parameter from the session.

- **Rules**: `webapiSelfUnbound` (high, 8.1) when the route changes data, handles customer data or has an identifier in its URL; `webapiSelfUnboundRead` (medium, 5.0) otherwise.
- **Why it matters**: `self` only checks that a customer is logged in. Without `<parameter name="customerId" force="true">%customer_id%</parameter>`, the customer can be taken from the request.
- **Limits**: A service that reads the customer from `UserContextInterface` is safe and still reported.

### GetWriteAntipattern
Detects `webapi.xml` routes whose HTTP verb contradicts the service method, such as a GET that deletes.

- **Rule**: `getWriteAntipattern` (high, 7.1)

### BrokenAcl
Detects ACL resources used by `adminhtml/menu.xml`, `webapi.xml` and `ADMIN_RESOURCE` constants that no `acl.xml` defines.

- **Severity**: Error. No security score: Magento only lets in the roles that have every permission, so nothing is exposed.
- **Limits**: A resource is only checked when its module is part of the scan. Magento core resources are not reported when `vendor` is excluded.

### AdminActionAcl
Detects admin controllers whose access does not depend on the role.

- **Rules**:
  - `adminActionAlwaysAllowed` (high, 7.5): `_isAllowed()` always returns `true`.
  - `adminActionDefaultAcl` (high, 7.2): neither `ADMIN_RESOURCE` nor `_isAllowed()`, or `ADMIN_RESOURCE` set to `Magento_Backend::admin`, which every admin account has.
  - `adminActionDefaultAclRead` (medium, 5.0): the same on an action that only displays data.
- **Limits**: A controller whose parent class is outside the scan is not reported, since the parent may hold the ACL.

### AdminGridAcl
Detects admin UI component listings with a data provider and no `<aclResource>`.

- **Rule**: `adminGridWithoutAcl` (medium, 5.4)
- **Why it matters**: Grid rows are served by the shared `mui/index/render` action, not by the controller of the page. Without `aclResource`, any admin account can read them.

### CsrfExposure
Detects actions another site can trigger in the browser of a logged-in user. Magento checks the form key of POST requests only.

- **Rules**:
  - `csrfValidationDisabled` (medium, 6.5): `validateForCsrf()` always returns `true` and the class shows no signature or token check.
  - `csrfStateChangeOverGet` (medium, 5.4): a storefront action saves or deletes data and accepts GET.
  - `csrfPublicAdminAction` (medium, 5.4): an admin action that can change data is listed in `$_publicActions`, so its secret key is not checked.
  - `csrfAdminStateChangeOverGet` (low, 3.1): an admin action saves or deletes data and accepts GET. The secret key protects it by default.

### UntrustedRequestInput
Follows request parameters to dangerous calls in controllers.

- **Rules**:
  - `requestDangerousSink` (critical, 9.3): `unserialize()`, `eval()`, `include`, a file function, `curl_init()` or a system command, in a storefront controller.
  - `requestDangerousSinkAdmin` (high, 7.2): the same in an admin controller.
  - `requestIdorCandidate` (high, 7.5): an order, address, customer, cart, invoice or shipment loaded by a request id, never compared with the session.
  - `requestOpenRedirect` (medium, 5.4): a redirect to a URL taken from the request.
- **Limits**: A value is followed when used in place or through one variable of the same file, not across methods or services.

### GraphQlAuthorization
Detects resolvers declared in `schema.graphqls` that neither read the user from the context nor pass the context on.

- **Rules**:
  - `graphqlMutationWithoutAuth` (critical, 9.1): the mutation saves, deletes or loads customer entities.
  - `graphqlSensitiveQueryWithoutAuth` (high, 7.5): the query loads customer entities from its arguments.
  - `graphqlCachedCustomerData` (high, 7.5): the query is cached with `cacheIdentity` but depends on the customer. The cache key holds the customer group, not the customer.
  - `graphqlMutationUnverified` (medium, 5.3): any other mutation open to guests.
- **Limits**: Only the fields of `Query` and `Mutation` are checked. Resolvers outside the scan are ignored.

## Severity Levels

| Level | Meaning | CI Behavior |
|-------|---------|-------------|
| `error` | Critical violation | Should block merges |
| `warning` | Important issue | Non-blocking |
| `note` | Informational | Non-blocking |

---

[Back to README](../README.md)
