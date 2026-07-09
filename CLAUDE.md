# CLAUDE.md

Guidance for AI assistants working in this repository.

## Project Overview

**Evoris Core** (`evoris/core`) is the core package of the Evoris CMS, implemented as a **Symfony bundle** (`EvorisCoreBundle`). It is an event-sourced CMS built on [`patchlevel/event-sourcing`](https://github.com/patchlevel/event-sourcing) and Symfony 6.4 components. It is a library/bundle consumed by a Symfony host application — it is **not runnable standalone** (no kernel, no public/ entrypoint).

- PHP >= 8.3
- PSR-4: `Evoris\Core\` → `src/`, `Evoris\Core\Tests\` → `tests/`
- Key deps: `patchlevel/event-sourcing` + bundle (^3.12), Symfony serializer/http-foundation/dependency-injection/config/routing (^6.4), Twig (^3.21)

## Commands

```bash
composer install          # install dependencies (composer.lock is gitignored)
vendor/bin/phpunit        # run tests (PHPUnit ^12, configured via phpunit.xml)
```

Unit tests live in `tests/` (namespace `Evoris\Core\Tests\`), mirroring the `src/` structure; shared test doubles go in `tests/Fixtures/`. CI runs the test suite on PHP 8.3 and 8.4 for every push to `main` and every pull request (`.github/workflows/ci.yml`). There is no linter, code-style, or static-analysis configuration in this repo.

## Architecture

### Event-sourcing flow (Command → Aggregate → Event → Projection)

1. **Commands** (`src/Command/`): plain readonly DTOs (`CreateWebspace`, `AddPage`, `DeployPage`). The target aggregate is identified via the `#[Id]` attribute on the `WebspaceId` property. Dispatched through patchlevel's `CommandBus` (see `PageController`).
2. **Aggregate** (`src/Aggregate/Webspace.php`): the single aggregate root, `#[Aggregate(name: 'evorisWebspace')]`. Command handlers are `#[Handle]` methods that validate and `recordThat(...)` events; state mutation happens only in `#[Apply]` methods. Pages are stored inside the aggregate as an array keyed by page id string.
3. **Events** (`src/Event/`): final classes with readonly promoted properties, named via `#[Event('evoris.…')]` (e.g. `evoris.page.added`, `evoris.webspace.created`). Page payloads are stored **serialized as JSON strings** inside events (Symfony Serializer), not as objects.
4. **Projection** (`src/Projection/PageProjection.php`): `#[Projector('pages')]` with `#[Subscribe(PageAdded::class)]` handlers writing to the DBAL table `projection_pages` (`#[Setup]`/`#[Teardown]` manage the schema). It also serves as the read model: `getPageByPath(host, path)`, `getPagesByWebspaceId(...)`.

### Page type system (attribute + compiler pass + registry)

- A "page type" is any service class marked with `#[Page(name: '...', template: '...')]` from `src/Atrribute/Page.php` (note the directory/namespace spelling — see Gotchas). Example: `src/Page/Page.php` → `#[Core\Page(name: 'page', template: '@evoris/page.html.twig')]`.
- `PagePass` (`src/DependecyInjection/PagePass.php`), registered in `EvorisCoreBundle::build()`, reflects over all container definitions, collects classes carrying the attribute, and injects the `name => ['class' => …, 'template' => …]` map into `PageRegistry` (`src/Service/PageRegistry.php`).
- `PageService` (`src/Service/PageService.php`) provides static reflection helpers (`getPageName()`, `getSlug()`, `getId()`) that read the attribute or duck-typed `slug`/`id` properties/methods, throwing `PageException` named constructors on failure.
- Host applications add their own page types by defining attributed service classes; the compiler pass picks them up automatically.

### Request handling / rendering

- `RequestListener` (`src/Listener/RequestListener.php`) is registered on `kernel.request`. It looks up the page by request host + path via `PageProjection::getPageByPath()`, resolves the page class/template from `PageRegistry`, deserializes the stored JSON content, renders the Twig template, and sets the response.
- Controllers (`src/Controller/`) are invokable `#[AsController]` classes using `#[Route]` attributes; routes are imported by the bundle under the `/evoris` prefix with the `evoris_` name prefix (see `EvorisCoreBundle::configureRoutes()` and `config/routes.yaml`). They load/save the `Webspace` aggregate through patchlevel's `RepositoryManager`.

### Bundle wiring (`src/EvorisCoreBundle.php`)

- `loadExtension()` imports `src/Resources/config/services.xml` (autowire/autoconfigure, prototype-registers everything under `Evoris\Core\`).
- `build()` adds the `PagePass` compiler pass.
- `prependExtension()` registers `src/Aggregate` and `src/Event` with `patchlevel_event_sourcing`, and `src/Resources/templates` as the `@evoris` Twig namespace.
- `Configuration` (`src/DependecyInjection/Configuration.php`) defines an `evoris_core.pages` config array (currently unused by the extension).

### Identifiers and exceptions

- `WebspaceId` / `PageId` (`src/Id/`) implement `AggregateRootId` via `RamseyUuidV7Behaviour` (UUID v7). Use `::generate()` / `::fromString()` / `->toString()`.
- Exceptions use static named constructors on `PageException` (e.g. `PageException::pageNotFoundByName($name)`) and implement `NovaExceptionInterface`.

## Conventions

- Final classes, constructor property promotion, `readonly` properties, PHP attributes over YAML/XML config wherever possible.
- Events are immutable DTOs with dotted `evoris.*` names; new events need an `#[Apply]` method on the aggregate and, if user-visible, a `#[Subscribe]` handler on the projection.
- User-facing strings in controllers are currently **German**.
- Serialization boundary: page objects must round-trip through the Symfony Serializer — `Webspace::addPage()` verifies `serialize($page) === serialize($deserializedPage)` and throws otherwise. Keep page classes serializer-friendly (public props / getters, no unserializable members).

## Gotchas (read before refactoring)

- **Load-bearing typos in directory/namespace names**: `src/Atrribute/` (namespace `Evoris\Core\Atrribute`) and `src/DependecyInjection/` (namespace `Evoris\Core\DependecyInjection`). Do **not** fix the spelling without renaming directories, namespaces, and every import together. Note that `services.xml` excludes the *correctly spelled* `DependencyInjection`, so the typo'd directory currently *does* get registered as services.
- **Dangling references (work in progress)**: `Evoris\Core\Page\PageInterface` and `Evoris\Core\Service\PageUtillity` are imported in several files (`Webspace`, `PageNormalizer`, events, `AddPage`) but the classes do not exist in this repo. Similarly, `PageController::listAction()` calls `$page->parent()` although the aggregate stores pages as arrays. Expect fatal errors on these paths; don't assume the codebase is fully consistent.
- **Templates come from the host app**: controllers render `webspace/create.html.twig`, `page/list.html.twig`, `page/create.html.twig`, which are not in this repo. Only `page.html.twig` ships in `src/Resources/templates/` (available as `@evoris/page.html.twig`).
- `PageNormalizer` (`src/Normalizer/PageNormalizer.php`) is a patchlevel hydrator normalizer that resolves page classes via `get_declared_classes()` — it only finds classes already loaded. It is untested because it depends on the missing `PageInterface`.
