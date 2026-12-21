# Configuração do core e do media-node

## Aplicação core

O `.env` do core controla Laravel, banco, storage e a API privada do MediaMTX:

```dotenv
MEDIA_NODE_ROLE=core
MEDIA_WORKER_ID=core-worker
MEDIA_WORKER_TOKEN=use-o-mesmo-token-aleatorio-no-core-e-no-media-node
MEDIAMTX_API_URL=http://mediamtx:9997
MEDIAMTX_API_TOKEN=token-opcional-da-api
MEDIAMTX_PUBLIC_RTMP_URL=rtmp://stream.example.com:1935
MEDIAMTX_PUBLIC_HLS_URL=https://stream.example.com/hls
MEDIAMTX_RECORD_SEGMENT_DURATION=15m
MEDIA_ARCHIVE_DISK=minio
MEDIA_DISK=minio
MINIO_ACCESS_KEY_ID=substitua
MINIO_SECRET_ACCESS_KEY=substitua
MINIO_BUCKET=nossa-casa
MINIO_ENDPOINT=http://minio:9000
MINIO_TEMPORARY_URL=https://storage.example.com
MINIO_USE_PATH_STYLE_ENDPOINT=true
```

`MINIO_ENDPOINT` é usado pelos containers. `MINIO_TEMPORARY_URL` é entregue ao navegador e precisa ser acessível pelos clientes.

## Media-node

O media-node recebe RTMP, entrega HLS, armazena gravações temporárias e envia metadados autenticados ao core. O `.env.media-node` deve conter:

```dotenv
APP_KEY=base64:substitua-por-uma-chave-aleatoria
MEDIA_WORKER_ID=media-node-1
MEDIA_WORKER_TOKEN=o-mesmo-token-do-core
MEDIA_CORE_URL=https://app.example.com
MEDIA_CORE_VERIFY_TLS=true
MEDIA_CORE_CONNECT_TIMEOUT=10
MEDIA_CORE_REQUEST_TIMEOUT=30
MEDIA_ARCHIVE_DISK=minio
MINIO_ACCESS_KEY_ID=substitua
MINIO_SECRET_ACCESS_KEY=substitua
MINIO_BUCKET=nossa-casa
MINIO_ENDPOINT=https://storage.internal.example.com
MINIO_USE_PATH_STYLE_ENDPOINT=true
MEDIA_API_BIND_IP=10.0.0.20
MEDIAMTX_API_PORT=9997
MEDIAMTX_HLS_PORT=8888
MEDIAMTX_RTMP_PORT=1935
```

O media-node deve alcançar o core por HTTPS e o storage pela rede privada. Mantenha o token do worker com pelo menos 64 caracteres aleatórios.

## Regras de rede

- publique 80/443 para a aplicação e o proxy HLS;
- publique 1935/TCP para o OBS quando RTMP for usado;
- mantenha 9997/TCP entre core e media-node em rede privada;
- mantenha MinIO 9000 e console 9001 privados;
- abra portas WebRTC somente quando esse recurso estiver habilitado.

## Configuração inicial do Evolution Go (WhatsApp) pelo administrador

A integração de WhatsApp usa o container interno `evolution-go` (e seu banco `evolution-db`) na rede privada do Docker — sem expor a porta `8080` para a internet.

### 1. Variáveis de ambiente (`.env`)

Defina antes de subir os containers:

```env
EVOLUTION_GO_URL=http://evolution-go:8080
EVOLUTION_GO_API_KEY=<chave-hex-de-32-caracteres>
EVOLUTION_GO_WEBHOOK_SECRET=<segredo-webhook-opcional>
EVOLUTION_DB_NAME=evolution
EVOLUTION_DB_USER=evolution
EVOLUTION_DB_PASSWORD=<senha-forte-postgres>
```

> Enquanto `EVOLUTION_GO_URL` e `EVOLUTION_GO_API_KEY` não estiverem configuradas no ambiente, a **Central de WhatsApp** (`/dashboard/whatsapp`) fica oculta e bloqueada para todas as igrejas.

### 2. Primeiro acesso pelo usuário `system`

1. Faça login com um usuário de perfil **`system`**.
2. No menu lateral da dashboard, clique em **Evolution Go** (abre `/manager/evolution` em nova aba).
3. Na tela de conexão do Evolution Go Manager, informe:
   - **Server URL**: `https://<seu-dominio>/manager/evolution` (ex.: `https://nossacasaapp.org/manager/evolution`)
   - **Global API Key**: o mesmo valor de `EVOLUTION_GO_API_KEY` configurado no `.env`.
4. Se o painel solicitar ativação de licença, conclua o fluxo normalmente: o retorno em `/manager/license/callback?code=...` é redirecionado automaticamente para dentro do proxy `/manager/evolution/manager/license/callback`.
5. Após validar o acesso, as igrejas poderão conectar seus números de WhatsApp via QR Code em **Dashboard → WhatsApp**.

## Integração com Meta (Facebook e Instagram)

As credenciais do aplicativo Meta são configuradas **no ambiente (`.env`)** uma única vez pelo administrador da plataforma. Depois de ativo no ambiente, **cada igreja** (Pastores e Equipe de Mídia) conecta sua própria Página do Facebook e conta profissional do Instagram via OAuth em **Dashboard → Redes Sociais**.

> Enquanto `META_APP_ID` e `META_APP_SECRET` não estiverem preenchidos no `.env`, o menu **Redes Sociais** (`/dashboard/social`) permanece oculto e bloqueado para todas as igrejas.

### 1. Criando o App no Meta for Developers

1. Acesse [developers.facebook.com](https://developers.facebook.com) e crie um aplicativo do tipo **Empresa (Business)**.
2. Adicione os produtos **Login do Facebook para Empresas** e **API do Instagram**.
3. Em **URIs de redirecionamento do OAuth válidos**, adicione:
   ```text
   https://<seu-dominio>/dashboard/social/oauth/callback
   ```
4. Solicite/ative as permissões necessárias: `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `instagram_basic` e `instagram_content_publish`.

### 2. Variáveis de ambiente (`.env`)

```env
META_APP_ID=<id-do-aplicativo-meta>
META_APP_SECRET=<chave-secreta-do-aplicativo-meta>
META_GRAPH_VERSION=v22.0
META_REDIRECT_URI=https://<seu-dominio>/dashboard/social/oauth/callback
```

Após reiniciar/limpar o cache de configuração (`php artisan config:clear`), o módulo **Redes Sociais** passa a aparecer automaticamente para Pastores e Equipe de Mídia.
