# CLAUDE.md

Guidance for AI assistants working in this repository.

## Project Overview

**Evoris Core** (`evoris/core`) is the core package of the Evoris CMS, implemented as a **Symfony bundle** (`EvorisCoreBundle`). It is an event-sourced CMS built on [`patchlevel/event-sourcing`](https://github.com/patchlevel/event-sourcing) and Symfony 6.4 components. It is a library/bundle consumed by a Symfony host application — it is **not runnable standalone** (no kernel, no public/ entrypoint).

- PHP >= 8.3
- PSR-4: `Evoris\Core\` → `src/`, `Evoris\Core\Tests\` → `tests/`
- Key deps: `patchlevel/event-sourcing` + bundle (^3.12), Symfony serializer/http-foundation/dependency-injection/config/routing (^6.4), http-kernel (^6.4 || ^7.0), `doctrine/dbal` (^3.8 || ^4.0), Twig (^3.21)

## Commands

```bash
composer install          # install dependencies (composer.lock is gitignored)
vendor/bin/phpunit        # run tests (PHPUnit ^12, configured via phpunit.xml)
```

Unit tests live in `tests/` (namespace `Evoris\Core\Tests\`), mirroring the `src/` structure; shared test doubles go in `tests/Fixtures/`. CI runs the test suite on PHP 8.3 and 8.4 for every push to `main` and every pull request (`.github/workflows/ci.yml`). There is no linter, code-style, or static-analysis configuration in this repo.

## Architecture

### Event-sourcing flow (Command → Aggregate → Event → Projection)

1. **Commands** (`src/Command/`): plain readonly DTOs (`CreateWebspace`, `AddPage`, `UpdatePage`, `RemovePage`, `DeployPage`). The target aggregate is identified via the `#[Id]` attribute on the `WebspaceId` property. Dispatched through patchlevel's `CommandBus` (see `PageController`).
2. **Aggregate** (`src/Aggregate/Webspace.php`): the single aggregate root, `#[Aggregate(name: 'evorisWebspace')]`. Command handlers are `#[Handle]` methods that validate and `recordThat(...)` events; state mutation happens only in `#[Apply]` methods. Pages are stored inside the aggregate as arrays keyed by page id string, shape `{slug, parent: ?string, title, type, content, deployed}`. Slugs are immutable after creation (`UpdatePage` changes title/content only).
3. **Events** (`src/Event/`): final classes with readonly promoted properties, named via `#[Event('evoris.…')]` (e.g. `evoris.page.added`, `evoris.webspace.created`). Page payloads are stored **serialized as JSON strings** inside events (Symfony Serializer), not as objects.
4. **Projection** (`src/Projection/PageProjection.php`): `#[Projector('pages')]` with `#[Subscribe]` handlers for `PageAdded`, `PageUpdated`, `PageRemoved` and `PagePublish` (sets `deployed_at`), writing to the DBAL table `projection_pages` (`#[Setup]`/`#[Teardown]` manage the schema). It also serves as the read model: `getPageByPath(host, path)`, `getPagesByWebspaceId(...)`. Note: `RequestListener` serves pages regardless of `deployed_at`.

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
- Serialization boundary: page objects must round-trip through the Symfony Serializer — `Webspace::addPage()` and `Webspace::updatePage()` verify `serialize($page) === serialize($deserializedPage)` and throw otherwise. Keep page classes serializer-friendly (public props / getters, no unserializable members).

## Gotchas (read before refactoring)

- **Load-bearing typos in directory/namespace names**: `src/Atrribute/` (namespace `Evoris\Core\Atrribute`) and `src/DependecyInjection/` (namespace `Evoris\Core\DependecyInjection`). Do **not** fix the spelling without renaming directories, namespaces, and every import together. `services.xml` excludes both spellings (`DependecyInjection` and `DependencyInjection`) so the compiler pass and `Configuration` are not registered as services.
- **Admin templates ship in the bundle**: controllers render `@evoris/webspace/create.html.twig`, `@evoris/page/list.html.twig`, `@evoris/page/create.html.twig`, `@evoris/page/edit.html.twig` from `src/Resources/templates/` (plain German HTML forms, no CSS framework). The front-end page template `@evoris/page.html.twig` also lives there. The admin templates use Twig's `path()` function, so the host app must provide the routing extension (symfony/twig-bridge).
- `PageInterface` (`src/Page/PageInterface.php`) is a **marker interface** with no methods — required only for pages that round-trip through `PageNormalizer`; host page types otherwise just need the `#[Page]` attribute.
- `PageNormalizer` (`src/Normalizer/PageNormalizer.php`) is a patchlevel hydrator normalizer **and** a PHP attribute; it must stay constructor-argument-free (it builds its own internal serializer) so `#[PageNormalizer()]` usage keeps working. It resolves page classes via `get_declared_classes()` — it only finds classes already loaded.
- Verification beyond unit tests: see `.claude/skills/verify/SKILL.md` for the host-app smoke-test recipe (real Twig + SQLite projection + command dispatch).
