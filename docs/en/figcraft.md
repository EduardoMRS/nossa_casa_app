# FigCraft CLI for Mocks and Prototypes

This project uses **FigCraft** (`.figcraft`) and `figcraft-cli` to version UI mocks, wireframes, and screen prototypes alongside the codebase.

## Design-first workflow

Every visual layout change or new screen follows a **design-first** process:

1. Update [`docs/design/nossa-casa-ui.figcraft`](../design/nossa-casa-ui.figcraft) first, including the real sidebar/public menus and screen elements.
2. Review and approve the layout in FigCraft before editing Vue/Tailwind code.
3. Keep `docs/design/nossa-casa-ui.figcraft` versioned in Git together with the implementation.

## Design file

- Main design file: [`docs/design/nossa-casa-ui.figcraft`](../design/nossa-casa-ui.figcraft)
- Open directly in the desktop app:

```bash
figcraft docs/design/nossa-casa-ui.figcraft
```

## Common `figcraft-cli` commands

### 1. Inspect pages, frames, and node counts

```bash
figcraft-cli info docs/design/nossa-casa-ui.figcraft
```

### 2. Render previews (PNG, JPG, WebP)

```bash
figcraft-cli render docs/design/nossa-casa-ui.figcraft /tmp/nossa-casa-preview.png
```

Export a specific frame or convert to another format (`.svg`, `.pdf`, `.json`, `.penpot`, `.fig`):

```bash
figcraft-cli convert docs/design/nossa-casa-ui.figcraft /tmp/nossa-casa-ui.svg
```

### 3. Generate or update mocks via headless script (`run`)

Create a JSON script containing an array of `{"command": "...", "params": {...}}` steps (for example, `node.create`, `frame.create`, `text.create`) and execute it atomically:

```bash
figcraft-cli run --in docs/design/nossa-casa-ui.figcraft --out docs/design/nossa-casa-ui.figcraft --in-place script.json
```

To create a new `.figcraft` file from scratch:

```bash
figcraft-cli run --out docs/design/new-prototype.figcraft script.json
```

List all available headless commands and their parameters:

```bash
figcraft-cli commands
```

### 4. Compare design revisions (`diff`)

```bash
figcraft-cli diff old.figcraft docs/design/nossa-casa-ui.figcraft
```

### 5. Deterministic font rendering in CI

Use `--no-system-fonts` (or `FIGCRAFT_NO_SYSTEM_FONTS=1`) when rendering previews in automated environments so text layout matches across machines.
