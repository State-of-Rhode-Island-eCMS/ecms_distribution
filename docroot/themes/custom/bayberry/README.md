# Bayberry

Bayberry is the eCMS front-end theme for sites built with Drupal Canvas.
It uses single directory components (SDC) and Tailwind CSS 4.

## Build

The theme needs Node 24. The version is in `.nvmrc`.

    nvm use
    npm ci
    npm run build

`npm run build` writes `dist/bayberry.css`. Git ignores `dist/`. CI builds
it before the artifact is made.

Use `npm run watch` during development.

## Components

Components live in `components/`. Canvas lists each component that has a
`*.component.yml` file with prop examples.

Generated with the help of an LLM.
