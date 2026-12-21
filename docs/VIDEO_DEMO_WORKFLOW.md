# Fluxo Padrão para Vídeos Demonstrativos (`nossa_casa_app`)

Este guia define o pipeline reutilizável para planejar, gravar, narrar e exportar vídeos demonstrativos do **Nossa Casa** (ou de recursos específicos) — tanto para pessoas quanto para agentes de IA.

> **Skill automática:** agentes no Antigravity devem ativar e seguir `.agent/skills/app-demo-video/SKILL.md` sempre que for solicitado um vídeo de demonstração.

---

## 1. Estrutura de Diretórios

```text
demo-videos/
├── scripts/   # Scripts de captura Playwright (*.mjs / *.ts) e helpers reutilizáveis
├── assets/    # Áudios de narração (voz própria ou TTS), trilhas e assets de apoio
└── output/    # Saídas brutas e renderizadas (ignorado pelo Git)
    ├── raw.webm         # Vídeo bruto capturado pelo Playwright
    └── demo-final.mp4   # Vídeo final H.264, 1080p, 30/60fps
```

`demo-videos/output/` já está listado no `.gitignore` para não pesar o repositório.

---

## 2. Contexto Técnico do Repositório

### Stack principal
- **Backend:** Laravel 13 (PHP 8.3+; container PHP 8.5), MySQL, MinIO (S3), MediaMTX, Laravel Reverb.
- **Frontend:** Vue 3, Inertia.js v3, TypeScript, Vite 8, Tailwind CSS v4.
- **Idiomas:** `pt` (padrão), `en`, `es`. A rota raiz `/` redireciona automaticamente para `/{locale}` (ex: `/pt`).

### Como subir o servidor local

1. **Docker Compose (recomendado — ambiente completo):**
   ```bash
   cp .env.example .env   # apenas na primeira vez
   docker compose up -d
   docker compose exec app php artisan migrate --force
   ```
   - **URL padrão:** `http://localhost` (porta definida por `APP_HTTP_PORT`, padrão `80` no `.env.example`, servida pelo Nginx em `docker-compose.yml`).
   - **Verificação rápida:**
     ```bash
     docker compose ps
     curl -sI http://localhost/pt | head -n 5
     ```

2. **Ambiente local sem Docker (`composer run dev`):**
   ```bash
   composer run dev
   ```
   Executa simultaneamente `php artisan serve` (`http://127.0.0.1:8000`), `php artisan queue:listen` e `npm run dev` (Vite HMR).
   - **URL padrão:** `http://127.0.0.1:8000` (ou `http://localhost:8000`).

> Sempre confirme qual URL está ativa antes de iniciar o Playwright (ex: variável `DEMO_BASE_URL=http://localhost`).

### Rotas principais para demonstrações

- **Públicas (prefixo `/{locale}`, ex: `/pt`):**
  - `/pt/posts` e `/pt/posts/{slug}` — publicações e notícias
  - `/pt/events`, `/pt/events/{slug}` e `/pt/events/{slug}/register` — eventos e inscrições
  - `/pt/gallery` — galeria de mídias
  - `/pt/library/bible` (alias `/pt/biblioteca/biblia`) — biblioteca bíblica
  - `/pt/live-streams/{liveStream}` (alias `/pt/transmissoes/{liveStream}`) — transmissões ao vivo
  - `/pt/store` — loja
  - `/pt/give` — doações / tesouraria pública
- **Autenticadas:**
  - `/dashboard` — painel administrativo
  - `/dashboard/classrooms/{classroom}/content` — conteúdo de turmas/salinhas
  - Demais rotas administrativas definidas em `routes/web.php`

### Autenticação e dados de exemplo (Seed)

Para evitar travar em telas de login ou listas vazias durante a gravação:

- **Seed de desenvolvimento:**
  ```bash
  docker compose exec app php artisan db:seed
  # ou localmente:
  php artisan db:seed
  ```
  O `DatabaseSeeder` executa `InitialAiModelSeeder`, `SystemUserSeeder`, `InitialCommunitySeeder`, `StarterKitSeeder` e, fora de produção (`! app()->isProduction()`), `DevelopmentDataSeeder` → `RelationTesterSeeder`.
- **O que o `RelationTesterSeeder` cria:**
  - Comunidade `Comunidade Cristã de Rondônia`
  - 4 igrejas com endereços, branding e conteúdo em português (ex: `assembleia-de-deus-machadinho-doeste`, `congregacao-ad-bom-futuro`, `primeira-igreja-batista-ji-parana`, `igreja-batista-esperanca-ariquemes`)
  - Posts, eventos, formulários, turmas/salinhas, pedidos de oração, versões da Bíblia e mídias de exemplo
  - Usuários de teste por perfil (todos com domínio `@nossacasa.test`, ex: `superadmin@nossacasa.test`, `church_leader@nossacasa.test`, `leader@nossacasa.test`, `media@nossacasa.test`, `member@nossacasa.test`, `child@nossacasa.test`, `visitante@nossacasa.test`)
- **Boas práticas de login na gravação:**
  - Nunca exiba senhas reais ou dados sensíveis na tela.
  - Passe credenciais de desenvolvimento apenas por variáveis de ambiente (`DEMO_EMAIL` e `DEMO_PASSWORD`), nunca hardcoded no script versionado.
  - Para telas autenticadas, prefira fazer login **antes** de iniciar o `recordVideo` e salvar a sessão em `demo-videos/output/auth-state.json` (`storageState`), para que o vídeo já comece limpo e autenticado (sem mostrar o formulário de senha, a menos que o próprio roteiro seja sobre login).

---

## 3. Dependências e Ferramentas

Status verificado no ambiente atual do projeto:

| Ferramenta | Status atual | Como instalar (quando necessário) |
| --- | --- | --- |
| **Node.js / npm** | Instalado (`v24.x`) | — |
| **FFmpeg / FFprobe** | Instalado (`/usr/bin/ffmpeg` 6.1.1) | — |
| **Python 3 / pip** | Instalado (`3.12`) | — |
| **Playwright** | Não consta no `package.json` | Preferir instalação isolada ou via `npx` sem alterar o `package.json` do app sem aprovação (ex: `npx playwright install chromium` ou pasta separada). |
| **`edge-tts`** | Não instalado | `pip install --user edge-tts` (ou `pipx install edge-tts` / venv dedicado) |
| **Remotion** | Não instalado | Opcional — usar apenas se precisar de zoom dinâmico, legendas animadas ou títulos sobrepostos (ex: em um projeto isolado `demo-videos/remotion/` para não poluir as dependências do app). |

> **Atenção:** conforme `AGENTS.md`, não altere dependências do `package.json` ou `composer.json` do aplicativo sem aprovação explícita.

---

## 4. Pipeline Padrão (4 Etapas)

### Etapa 1 — Roteiro e Cenas
Antes de gravar qualquer vídeo:
1. Propor um roteiro curto (**30 a 60 segundos**) dividido em cenas numeradas.
2. Para cada cena, incluir:
   - Tempo estimado (ex: `00s–08s`)
   - Ações na tela (rotas, cliques, rolagem, interações)
   - Texto exato da narração
3. Informar formato (**horizontal `1920x1080`** padrão ou **vertical `1080x1920`** para Reels/Shorts) e fonte de áudio prevista (Opção A ou B).
4. **Aguardar aprovação do usuário** antes de avançar para a gravação.

### Etapa 2 — Captura Automatizada (Playwright)
- **Resolução padrão:** `1920x1080` (ou `1080x1920` se solicitado formato vertical/Reels).
- **Gravação:** `recordVideo` ativo no contexto do Playwright, salvando o vídeo bruto em `demo-videos/output/raw.webm`.
- **Simulação realista de uso humano:**
  - Pausas naturais entre ações (`waitForTimeout` planejado conforme o tempo da narração).
  - Rolagem suave (`behavior: 'smooth'`).
  - Movimento gradual do cursor (`page.mouse.move(x, y, { steps: 18 })`).
  - Destaque visual discreto nos cliques (ex: injeção de CSS/elemento temporário de *ripple* suave no `addInitScript`, sem poluir a UI).
- **Pré-requisitos antes de rodar o script:**
  - Validar que o servidor local responde HTTP 2xx/3xx na URL alvo.
  - Garantir que os dados de seed necessários existem para evitar telas vazias.
  - Se a cena exigir login, autenticar antes ou reutilizar `storageState`.

Exemplo mínimo de estrutura para scripts em `demo-videos/scripts/`:

```js
// demo-videos/scripts/example-demo.mjs
import { chromium } from 'playwright';

const BASE_URL = process.env.DEMO_BASE_URL ?? 'http://localhost';
const IS_VERTICAL = process.env.DEMO_VERTICAL === '1';
const VIEWPORT = IS_VERTICAL
  ? { width: 1080, height: 1920 }
  : { width: 1920, height: 1080 };

async function humanScroll(page, top) {
  await page.evaluate(
    (y) => window.scrollTo({ top: y, behavior: 'smooth' }),
    top,
  );
  await page.waitForTimeout(900);
}

async function run() {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: VIEWPORT,
    recordVideo: { dir: 'demo-videos/output', size: VIEWPORT },
  });

  // Destaque discreto nos cliques
  await context.addInitScript(() => {
    window.addEventListener('pointerdown', (e) => {
      const ripple = document.createElement('div');
      ripple.style.cssText = `
        position: fixed; left: ${e.clientX - 16}px; top: ${e.clientY - 16}px;
        width: 32px; height: 32px; border-radius: 9999px;
        border: 2px solid rgba(255,255,255,0.9);
        background: rgba(59,130,246,0.28);
        pointer-events: none; z-index: 2147483647;
        transition: transform 0.35s ease-out, opacity 0.35s ease-out;
      `;
      document.body.appendChild(ripple);
      requestAnimationFrame(() => {
        ripple.style.transform = 'scale(1.9)';
        ripple.style.opacity = '0';
      });
      setTimeout(() => ripple.remove(), 380);
    });
  });

  const page = await context.newPage();
  await page.goto(`${BASE_URL}/pt`, { waitUntil: 'networkidle' });
  await page.waitForTimeout(2000);
  await humanScroll(page, 600);
  await page.waitForTimeout(2000);

  const videoPath = await page.video()?.path();
  await context.close();
  await browser.close();
  console.log('Raw video saved at:', videoPath);
}

run();
```

### Etapa 3 — Narração (Áudio)
- **Opção A (Voz própria):** verificar se já existe um arquivo de áudio fornecido em `demo-videos/assets/` (ex: `.mp3`, `.wav`, `.m4a`).
- **Opção B (Voz sintética via terminal):** se solicitado gerar a voz automaticamente, usar `edge-tts` com voz em português do Brasil:
  - Masculina: `pt-BR-AntonioNeural`
  - Feminina: `pt-BR-FranciscaNeural`

  Exemplo:
  ```bash
  edge-tts \
    --voice pt-BR-AntonioNeural \
    --text "Texto completo aprovado do roteiro..." \
    --write-media demo-videos/assets/narracao.mp3
  ```

- Medir a duração exata do áudio com `ffprobe` para guiar a sincronia da Etapa 4:
  ```bash
  ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 demo-videos/assets/narracao.mp3
  ```

### Etapa 4 — Edição, Sincronia e Exportação (FFmpeg / Remotion)
- Comparar a duração do vídeo (`demo-videos/output/raw.webm`) com a duração da narração (`ffprobe`).
- **FFmpeg (padrão para cortes limpos, ajuste de velocidade e mux de áudio):**
  ```bash
  ffmpeg -y \
    -i demo-videos/output/raw.webm \
    -i demo-videos/assets/narracao.mp3 \
    -c:v libx264 -preset medium -crf 20 -pix_fmt yuv420p -r 30 \
    -c:a aac -b:a 192k \
    -movflags +faststart \
    -shortest \
    demo-videos/output/demo-final.mp4
  ```
  - Para ajustar levemente a velocidade do vídeo quando houver pequena diferença de duração em relação ao áudio, usar `-filter:v "setpts=FATOR*PTS"` (ex: `FATOR = duracao_audio / duracao_video`).
  - Para exportar em 60fps, substituir `-r 30` por `-r 60`.
- **Remotion (quando solicitado visual mais elaborado):**
  - Usar quando o vídeo precisar de zoom dinâmico, legendas sincronizadas, títulos de abertura/encerramento ou transições sobrepostas.
  - Renderizar para `demo-videos/output/demo-final.mp4` (H.264, 1080p, 30/60fps).
- **Validação final:**
  ```bash
  ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 demo-videos/output/demo-final.mp4
  ```

---

## 5. Regras Obrigatórias de Execução

1. **Segurança e privacidade:** nunca grave com senhas reais, tokens, chaves `.env` ou dados sensíveis visíveis na tela.
2. **Servidor ativo:** sempre valide se o servidor local está rodando antes de iniciar o Playwright.
3. **Aprovação prévia do roteiro:** nunca pule a Etapa 1; aguarde aprovação antes de gravar.
4. **Saída e relatório final:** ao concluir qualquer vídeo, informar explicitamente:
   - o **caminho exato** do arquivo `.mp4` gerado (ex: `demo-videos/output/demo-final.mp4`);
   - a **duração total** em segundos (obtida via `ffprobe`).
5. **Versionamento limpo:** manter scripts reutilizáveis em `demo-videos/scripts/`, mas nunca commitar arquivos grandes de `demo-videos/output/`.
