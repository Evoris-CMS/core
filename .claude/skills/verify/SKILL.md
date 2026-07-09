---
name: verify
description: Verify Evoris Core changes end-to-end by simulating a host application at the bundle's package boundary (real Twig, SQLite projection, real command dispatch).
---

# Verifying Evoris Core

This repo is a Symfony bundle with no kernel or entrypoint, so there is no app
to launch. The runtime surface is the package boundary: wire the bundle's
public classes together the way a host application would and drive the flow.

## Setup

```bash
composer install
```

## Drive the full CMS flow

Write a PHP script (in a temp dir) that requires `vendor/autoload.php` and wires:

- **Twig**: `FilesystemLoader` with `addPath('src/Resources/templates', 'evoris')`,
  plus a stub `path()` TwigFunction (the host's router normally provides it).
- **Projection**: `PageProjection` on a real SQLite connection
  (`DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])`),
  then `->create()`.
- **PageRegistry**: run the real `PagePass` over a `ContainerBuilder` that
  registers `PageRegistry` (with `$pages` = `[]`) and the page-type classes.
- **Repository/CommandBus**: anonymous classes implementing patchlevel's
  `Repository`/`RepositoryManager`/`CommandBus` interfaces; `save()` feeds
  `releaseEvents()` into the projection handlers (`onPageAdded`, `onPageUpdated`,
  `onPageRemoved`, `onPagePublish`).
- **Serializer**: `new Serializer([new PropertyNormalizer()], [new JsonEncoder()])`.

Then exercise, in order: `CreateWebspaceAction` (POST hostname) →
`PageController::createAction` → `listAction` → `RequestListener` with
`Request::create('http://<host>/<slug>')` as MAIN_REQUEST (response body must be
the rendered page content) → `editAction` (POST) → `deployAction` (check
`deployed_at` in `projection_pages`) → `deleteAction`.

Worth probing: delete a page that has children (must render the German error in
the list), nested paths (`/parent/child` must render), unknown path (listener
must set no response), `editAction` with unknown pageId (NotFoundHttpException).

## Gotchas

- Controllers read route params from `$request->attributes` — set
  `webspaceId`/`pageId` attributes manually on the Request.
- `RequestListener` only reacts to MAIN_REQUEST events.
- Unit tests: `vendor/bin/phpunit` (but the smoke flow above is the actual
  verification).
