---
name: app-demo-video
description: Planeja, captura, narra e exporta vídeos demonstrativos do app Nossa Casa (1080p horizontal ou vertical/Reels) usando Playwright, edge-tts e FFmpeg/Remotion. Ative sempre que o usuário pedir para gravar, criar ou gerar um vídeo demonstrativo do web app ou de um recurso específico.
---

# App Demo Video (`nossa_casa_app`)

Siga este pipeline padrão sempre que o usuário pedir um vídeo demonstrativo do **Nossa Casa** ou de um recurso específico. A referência completa para humanos está em [docs/VIDEO_DEMO_WORKFLOW.md](../../../docs/VIDEO_DEMO_WORKFLOW.md).

## Contexto do Projeto

- **Stack:** Laravel 13 (PHP 8.3+), Vue 3, Inertia.js v3, TypeScript, Vite 8, MySQL, MinIO, MediaMTX.
- **Servidor local:**
  - Docker (recomendado): `docker compose up -d` → `http://localhost` (porta `APP_HTTP_PORT`, padrão `80`).
  - Sem Docker: `composer run dev` → `http://127.0.0.1:8000` (Laravel + queue + Vite HMR).
- **Locale e rotas:** `/` redireciona para `/{locale}` (padrão `/pt`).
  - Públicas: `/pt/posts`, `/pt/events`, `/pt/gallery`, `/pt/library/bible` (`/pt/biblioteca/biblia`), `/pt/live-streams/{liveStream}`, `/pt/store`, `/pt/give`.
  - Autenticadas: `/dashboard`, `/dashboard/classrooms/{classroom}/content`, etc.
- **Seed de dados:** `php artisan db:seed` (ou `docker compose exec app php artisan db:seed`). Fora de produção executa `RelationTesterSeeder` com dados em português e usuários `@nossacasa.test`.
- **Diretórios:**
  - Scripts Playwright: `demo-videos/scripts/`
  - Áudios e assets: `demo-videos/assets/`
  - Saída (ignorada no Git): `demo-videos/output/` (`raw.webm` e `demo-final.mp4`).
- **Ferramentas do ambiente:** FFmpeg/FFprobe, Node.js e Python 3 estão instalados. Playwright, `edge-tts` e Remotion **não** estão no `package.json` — não altere dependências do app sem aprovação explícita.

## Pipeline em 4 Etapas

### Etapa 1 — Roteiro e Cenas (aguardar aprovação)
1. Proponha um roteiro curto de **30 a 60 segundos**, dividido em cenas numeradas.
2. Para cada cena, informe: duração estimada, ações na tela (rota, cliques, rolagem) e texto da narração.
3. Confirme formato (`1920x1080` horizontal padrão ou `1080x1920` vertical/Reels) e opção de áudio (Opção A voz própria ou Opção B `edge-tts`).
4. **Pare e aguarde aprovação do usuário antes de gravar.**

### Etapa 2 — Captura Automatizada (Playwright)
1. **Valide o servidor local** antes de iniciar (ex: `curl -sI "${DEMO_BASE_URL:-http://localhost}/pt"`). Se não responder, avise ou suba o ambiente.
2. Garanta dados de exemplo (seed) para não gravar telas vazias. Para áreas autenticadas, autentique antes de iniciar `recordVideo` usando variáveis de ambiente (`DEMO_EMAIL`, `DEMO_PASSWORD`) e `storageState`.
3. Use `1920x1080` (ou `1080x1920` para vertical/Reels) com `recordVideo` salvando em `demo-videos/output/raw.webm`.
4. Simule uso humano realista:
   - pausas naturais entre ações;
   - rolagem suave (`window.scrollTo({ behavior: 'smooth' })`);
   - movimento gradual do cursor (`mouse.move` com `steps`);
   - destaque visual discreto nos cliques (ripple suave via `addInitScript`).
5. Salve o script reutilizável em `demo-videos/scripts/<nome-da-demo>.mjs`.

### Etapa 3 — Narração (Áudio)
- **Opção A (Voz própria):** verifique primeiro se existe arquivo de áudio fornecido pelo usuário em `demo-videos/assets/`.
- **Opção B (Voz sintética):** se o usuário pedir voz gerada automaticamente, use `edge-tts` em português (`pt-BR-AntonioNeural` ou `pt-BR-FranciscaNeural`) para gerar o `.mp3` em `demo-videos/assets/`:
  ```bash
  edge-tts --voice pt-BR-AntonioNeural --text "<roteiro>" --write-media demo-videos/assets/narracao.mp3
  ```
- Meça a duração exata do áudio com `ffprobe` antes de editar.

### Etapa 4 — Edição, Sincronia e Exportação (FFmpeg / Remotion)
1. Sincronize a duração das cenas/pausas do vídeo bruto com a duração do áudio de narração.
2. Use **FFmpeg** (cortes limpos, ajuste de velocidade com `setpts` se necessário e junção de áudio + vídeo) ou **Remotion** (apenas se precisar de zoom dinâmico, legendas ou títulos sobrepostos).
3. Exporte em **`demo-videos/output/demo-final.mp4`** com codec **H.264**, **1080p**, **30/60fps**, `-pix_fmt yuv420p` e `-movflags +faststart`.
4. Confirme a duração final via `ffprobe`.

## Regras Obrigatórias

- **Nunca** grave com senhas reais, tokens, chaves `.env` ou dados sensíveis visíveis na tela.
- **Sempre** valide se o servidor local está rodando antes de iniciar o Playwright.
- **Sempre** aguarde aprovação do roteiro (Etapa 1) antes de gravar.
- Ao finalizar, informe sempre o **caminho exato** do arquivo `.mp4` gerado e a **duração total** (via `ffprobe`).
