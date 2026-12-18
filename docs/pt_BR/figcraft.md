# FigCraft CLI para Mocks e Protótipos

Este projeto utiliza o **FigCraft** (`.figcraft`) e o `figcraft-cli` para versionar mocks de interface, wireframes e protótipos de telas junto com o código-fonte.

## Fluxo Design-First (aprovação antes do código)

Toda atualização de layout ou criação de nova tela segue o fluxo **design-first**:

1. Atualize primeiro o arquivo [`docs/design/nossa-casa-ui.figcraft`](../design/nossa-casa-ui.figcraft) com a tela completa (incluindo menus reais da sidebar/portal e componentes).
2. Abra no FigCraft para revisão e aprovação visual antes de alterar o código Vue/Tailwind.
3. Mantenha o arquivo `docs/design/nossa-casa-ui.figcraft` versionado no Git junto com o código.

## Arquivo de design

- Arquivo principal versionado: [`docs/design/nossa-casa-ui.figcraft`](../design/nossa-casa-ui.figcraft)
- Para abrir diretamente no aplicativo desktop:

```bash
figcraft docs/design/nossa-casa-ui.figcraft
```

## Comandos principais do `figcraft-cli`

### 1. Inspecionar páginas, frames e contagem de nós

```bash
figcraft-cli info docs/design/nossa-casa-ui.figcraft
```

### 2. Renderizar pré-visualizações (PNG, JPG, WebP)

```bash
figcraft-cli render docs/design/nossa-casa-ui.figcraft /tmp/nossa-casa-preview.png
```

Exportar ou converter para outros formatos (`.svg`, `.pdf`, `.json`, `.penpot`, `.fig`):

```bash
figcraft-cli convert docs/design/nossa-casa-ui.figcraft /tmp/nossa-casa-ui.svg
```

### 3. Gerar ou atualizar mocks via script headless (`run`)

Crie um arquivo JSON com um array de passos `{"command": "...", "params": {...}}` (por exemplo `node.create`, `frame.create`, `text.create`) e execute de forma atômica:

```bash
figcraft-cli run --in docs/design/nossa-casa-ui.figcraft --out docs/design/nossa-casa-ui.figcraft --in-place script.json
```

Para gerar um novo arquivo `.figcraft` do zero:

```bash
figcraft-cli run --out docs/design/novo-prototipo.figcraft script.json
```

Para listar todos os comandos e parâmetros suportados:

```bash
figcraft-cli commands
```

### 4. Comparar revisões de design (`diff`)

```bash
figcraft-cli diff antigo.figcraft docs/design/nossa-casa-ui.figcraft
```

### 5. Renderização determinística em CI

Use `--no-system-fonts` (ou `FIGCRAFT_NO_SYSTEM_FONTS=1`) ao renderizar imagens em ambientes automatizados para garantir que a tipografia fique idêntica entre máquinas.
