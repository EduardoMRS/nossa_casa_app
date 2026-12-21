# Core and media-node configuration

## Core application

The core `.env` controls the Laravel application, database, storage, and the
private MediaMTX API:

```dotenv
MEDIA_NODE_ROLE=core
MEDIA_WORKER_ID=core-worker
MEDIA_WORKER_TOKEN=use-the-same-random-token-on-core-and-media-node

MEDIAMTX_API_URL=http://mediamtx:9997
MEDIAMTX_API_TOKEN=optional-api-token
MEDIAMTX_PUBLIC_RTMP_URL=rtmp://stream.example.com:1935
MEDIAMTX_PUBLIC_HLS_URL=https://stream.example.com/hls
MEDIAMTX_RECORD_SEGMENT_DURATION=15m

MEDIA_ARCHIVE_DISK=minio
MEDIA_DISK=minio
MINIO_ACCESS_KEY_ID=replace-me
MINIO_SECRET_ACCESS_KEY=replace-me
MINIO_BUCKET=nossa-casa
MINIO_ENDPOINT=http://minio:9000
MINIO_TEMPORARY_URL=https://storage.example.com
MINIO_USE_PATH_STYLE_ENDPOINT=true
```

`MINIO_ENDPOINT` is used by containers. `MINIO_TEMPORARY_URL` is delivered to
browsers and must be reachable by clients. They may be different URLs.

## Media node

The media-node receives RTMP, serves HLS, stores temporary recordings, and
sends authenticated metadata to the core. Its `.env.media-node` should contain:

```dotenv
APP_KEY=base64:replace-with-a-random-key
MEDIA_WORKER_ID=media-node-1
MEDIA_WORKER_TOKEN=the-same-token-as-the-core

MEDIA_CORE_URL=https://app.example.com
MEDIA_CORE_VERIFY_TLS=true
MEDIA_CORE_CONNECT_TIMEOUT=10
MEDIA_CORE_REQUEST_TIMEOUT=30

MEDIA_ARCHIVE_DISK=minio
MINIO_ACCESS_KEY_ID=replace-me
MINIO_SECRET_ACCESS_KEY=replace-me
MINIO_BUCKET=nossa-casa
MINIO_ENDPOINT=https://storage.internal.example.com
MINIO_USE_PATH_STYLE_ENDPOINT=true

MEDIA_API_BIND_IP=10.0.0.20
MEDIAMTX_API_PORT=9997
MEDIAMTX_HLS_PORT=8888
MEDIAMTX_RTMP_PORT=1935
```

The media-node must reach the core over HTTPS and the shared storage over the
private network. Keep the worker token at least 64 random characters and
rotate it after a suspected leak.

## Network rules

- Publish 80/443 for the application and HLS reverse proxy.
- Publish 1935/TCP for OBS when RTMP ingest is required.
- Keep 9997/TCP private between the core and media-node.
- Keep MinIO 9000 and its console 9001 private.
- Open WebRTC ports only when WebRTC is enabled.

## Initial Evolution Go (WhatsApp) setup by system admin

The WhatsApp integration runs on the internal `evolution-go` container (backed by `evolution-db`) inside the private Docker network — port `8080` is never exposed to the public host.

### 1. Environment variables (`.env`)

Configure these variables before starting the stack:

```env
EVOLUTION_GO_URL=http://evolution-go:8080
EVOLUTION_GO_API_KEY=<32-char-hex-key>
EVOLUTION_GO_WEBHOOK_SECRET=<optional-webhook-secret>
EVOLUTION_DB_NAME=evolution
EVOLUTION_DB_USER=evolution
EVOLUTION_DB_PASSWORD=<strong-postgres-password>
```

> Until both `EVOLUTION_GO_URL` and `EVOLUTION_GO_API_KEY` are configured, the **WhatsApp Inbox** (`/dashboard/whatsapp`) remains hidden and disabled for all church users.

### 2. First-time setup by the `system` user

1. Sign in with a **`system`** role account.
2. Open **Evolution Go** from the dashboard sidebar (opens `/manager/evolution` in a new tab).
3. In the Evolution Go Manager connection form, enter:
   - **Server URL**: `https://<your-domain>/manager/evolution` (e.g. `https://nossacasaapp.org/manager/evolution`)
   - **Global API Key**: the exact value set in `EVOLUTION_GO_API_KEY`.
4. If license activation is requested, complete the flow normally: the callback at `/manager/license/callback?code=...` is automatically forwarded into `/manager/evolution/manager/license/callback`.
5. Once connected, churches can pair their WhatsApp numbers via QR Code under **Dashboard → WhatsApp**.

## Meta integration (Facebook & Instagram)

The Meta App credentials are configured **once in the server environment (`.env`)** by the platform administrator. Once configured, **each church** (Pastors and Media team) connects its own Facebook Page and linked Instagram Professional account via OAuth under **Dashboard → Social Media**.

> Until both `META_APP_ID` and `META_APP_SECRET` are set in `.env`, the **Social Media** menu (`/dashboard/social`) stays hidden and disabled for all churches.

### 1. Creating the Meta App

1. Go to [developers.facebook.com](https://developers.facebook.com) and create a **Business** type app.
2. Add **Facebook Login for Business** and **Instagram Graph API**.
3. Under **Valid OAuth Redirect URIs**, add:
   ```text
   https://<your-domain>/dashboard/social/oauth/callback
   ```
4. Enable the required permissions: `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `instagram_basic`, and `instagram_content_publish`.

### 2. Environment variables (`.env`)

```env
META_APP_ID=<meta-app-id>
META_APP_SECRET=<meta-app-secret>
META_GRAPH_VERSION=v22.0
META_REDIRECT_URI=https://<your-domain>/dashboard/social/oauth/callback
```

After clearing config cache (`php artisan config:clear`), the **Social Media** module becomes visible to Pastors and Media staff.
