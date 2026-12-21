# eCMS Canvas components

Canvas creates a component for each block. It switches off the components of
blocks from core modules, and every content block (`block_content`) is one.
Canvas sets the status once, when it creates the component. After that, the
site owner changes it.

This module switches on a new component when a subscriber asks for it. It
does nothing to existing components, so a component switched off later stays
off.

## Content block types

A recipe marks a block type, and each new block of that type gets a component
that is switched on. List the module under `install:`, then set the flag. A
config action also updates a block type that already exists, because a recipe
skips config that is already there:

```yaml
config:
  actions:
    block_content.type.office_hours:
      setThirdPartySetting:
        module: ecms_canvas_components
        key: enable_component
        value: true
```

A block type that only a new recipe creates can carry the flag in its config
file instead:

```yaml
dependencies:
  module:
    - ecms_canvas_components
third_party_settings:
  ecms_canvas_components:
    enable_component: true
```

`recipes/ecms_office_hours` uses the config action.

## Other components

`ComponentHooks::componentPresave()` dispatches
`Drupal\ecms_canvas_components\Event\InitialComponentStatusEvent` for each new
component that Canvas switched off. A subscriber calls `$event->enable()` to
switch it on. `getSource()` and `getSourceLocalId()` name the component, such
as `block` and `block_content:<uuid>`. `BlockContentTypeSubscriber` handles
content block types.

The module does not depend on Canvas. Without Canvas, no component is created
and the module does nothing.
