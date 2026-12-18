# Design-First UI Workflow (FigCraft)

Whenever a task involves creating a new screen or changing the visual layout/structure of an existing page or major component:

1. **Prototype in FigCraft first**: Update `docs/design/nossa-casa-ui.figcraft` (using `figcraft-cli run` or FigCraft desktop) with a faithful representation of the screen, including the real navigation menus (`AppSidebar` / public header), controls, and hierarchy.
2. **Wait for approval**: Present the updated `.figcraft` file (and optional rendered preview via `figcraft-cli render`) for user approval **before** modifying Vue templates or layout code.
3. **Implement to match**: Once approved, implement the Vue/Tailwind changes to match the approved FigCraft frame and keep `docs/design/nossa-casa-ui.figcraft` versioned in Git alongside the code.
