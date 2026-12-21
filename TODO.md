# TODO — Nossa Casa

Backlog de funcionalidades planejadas. Lembretes de padrão do projeto:
identificadores, rotas e documentação técnica em inglês; textos ao usuário
sempre pelo sistema de tradução (`lang/pt`, `lang/en`). Toda alteração deve ter
teste (Pest) e passar pelo Pint antes de concluir.

---

## 1. Mapa de acessos / visitantes (analytics de páginas públicas) — ✅ concluído

Registrar um log de acessos **sem vincular ID de usuário**, guardando IP e
origem geográfica aproximada, para construir um fluxo de acessos e um mapa de
visitantes. Monitora **apenas páginas públicas**.

- [x] Criar migration + model para o log de acesso (`PublicAccessLog`):
      IP (hasheado), origem aproximada (país/região/cidade/lat/lon), rota/página,
      referer, user-agent, locale, `visited_at`. Não armazena `user_id`.
- [x] Middleware (`LogPublicAccess`, terminável) registra acessos somente em
      páginas públicas (ignora área autenticada, dashboard, api, assets,
      well-known, respostas não-200 e não-HTML).
- [x] Resolver origem aproximada a partir do IP (`VisitorGeolocator`, provedor
      configurável via `services.ip_geolocation`, cache por IP, desabilitado por
      padrão, fallback seguro para IP privado/local).
- [x] Privacidade: IP armazenado como HMAC-SHA256 (salt = app.key); nunca em
      texto puro. Config de retenção/toggle em `.env` (LGPD).
- [x] Agregação para o mapa de visitantes (`PublicAccessLogger::visitorMap`,
      por região/país e período).
- [x] Testes de feature (`tests/Feature/PublicAccessLogTest.php`): registra em
      rota pública, não registra em rota privada/POST/JSON, não grava `user_id`,
      hasheia IP e agrega o mapa.

> Nota de ambiente: Pest/Pint não puderam ser executados nesta máquina
> (`vendor/` ausente; `composer` falha por faltar `ext-intl`/`ext-curl`).
> Verificação feita via `php -l` em todos os arquivos. Rodar
> `php artisan test --filter=PublicAccessLog` e `vendor/bin/pint --dirty` em
> ambiente com dependências instaladas.

## 2. Sistema de grupos (células, estudos bíblicos, etc.) — ✅ concluído

Grupos organizados por **categorias** (ex.: célula, estudo bíblico), com
**local** e um ou mais **responsáveis**.

- [x] Migration + model `Group` (categoria, nome, slug, descrição, `is_public`,
      local via `Address` morphOne, vínculo com `Church`).
- [x] Relacionamento de responsáveis (um ou vários) via pivô `group_user`.
- [x] Adicionado `CategoryType::GROUP` e reaproveitado `Category` (morphToMany).
- [x] CRUD administrativo (`Admin\GroupController` + `Admin/Groups.vue`) sob
      `/dashboard/groups` com `role:church_leader|superadmin|system` e checagem
      `ensureCanCreate/ensureCanManage` (escopo por igreja).
- [x] Exibição pública no portal (`GroupPortalController` + `Groups/Index.vue`)
      em `/{locale}/groups`, somente grupos `is_public`.
- [x] `GroupFactory`, `GroupPolicy` e testes de feature
      (`GroupManagementTest`, 6/6) + Pint.

## 3. Tesouraria (dízimos e ofertas) — ✅ concluído (gateway externo é fase futura)

Controle de dízimos e ofertas com relatório mensal exportável. Usuários
logados **ou não** podem registrar oferta/dízimo. **Sem pagamento dentro da
aplicação nesta fase.**

Acesso restrito a: **tesoureiro, pastor (church_leader) e system**.

- [x] Papel de tesouraria: adicionado `UserRole::TREASURER`; acesso à gestão =
      `treasurer`/`church_leader`/`superadmin`/`system` (via middleware
      `role:treasurer|church_leader|superadmin|system` e `ensureCanManageTreasury`).
      Terminologia `treasurer`/`finance` adicionada em config + lang.
- [x] Migrations + models: `treasury_settings` (Pix/conta por igreja, campos
      sensíveis `encrypted`) e `contributions` (tipo dízimo/oferta, valor,
      `user_id` nullable para anônimo, data).
- [x] Registro por usuário anônimo ou logado (`/{locale}/give`,
      `TreasuryController@contribute`).
- [x] Tela de configurações restrita (`/dashboard/treasury`,
      `Admin/Treasury.vue`) + página pública `Treasury/Contribute.vue`.
- [x] Relatório mensal + exportação CSV (`TreasuryController@export`).
- [x] Autorização garantindo acesso só a tesoureiro/church_leader/system.
- [ ] (Fase futura) Integração com gateway de pagamento externo.
- [x] Testes de feature (`TreasuryManagementTest`, 7/7: anônimo, logado,
      não-aceitando, permissão, criptografia, relatório/export) + Pint.

## 4. Internacionalização — espanhol + revisão de traduções — ✅ concluído

Suporte a espanhol adicionado, com paridade de chaves garantida entre os
idiomas.

- [x] Criado `lang/es` espelhando `lang/pt`/`lang/en` (24 arquivos).
- [x] Todas as chaves traduzidas para espanhol (backend PHP + `es.json` com
      1581 chaves do frontend).
- [x] Paridade de chaves `pt`/`en`/`es` conferida (0 divergências de chaves e
      de placeholders, via script e teste).
- [x] `es` registrado como locale suportado: `i18n.ts`, `LocaleSwitcher.vue`;
      `app.ts` deriva de `supportedLocales`. Backend já suportava via
      `APP_LOCALES=en,pt,es`.
- [x] `LocalizationAudit.test.ts` generalizado para checar `pt` e `es` contra
      `en` (chaves + placeholders). `npm run test:frontend`: 80/80.

## 5. Dashboard administrativa contextual — ✅ concluído

Dashboard mostra dados relevantes **por papel do usuário** (contexto church).

- [x] Botões de módulos removidos no contexto church (sidebar já cobre); mantidos
      só no dashboard de plataforma.
- [x] Últimas atividades (posts/eventos/mídias recentes da igreja).
- [x] Mapa de acessos (consome o módulo 1, `PublicAccessLogger::visitorMap`;
      visível só a church_leader/superadmin/system).
- [x] Conteúdos mais curtidos (posts/mídias por nº de reações, escopo da igreja).
- [x] Atalhos rápidos (criar publicação/evento, galeria) variando por papel.
- [x] Últimos pedidos de oração (visível a leader+; marca anônimos).
- [x] Widget de tesouraria (totais do mês dízimo/oferta; visível a
      treasurer/church_leader/superadmin/system).
- [x] Widgets variam conforme o papel (`DashboardInsights` com gates por papel).
- [x] Testes de feature (`DashboardInsightsTest`, 6/6) validando dados e
      visibilidade por papel + Pint.

> Implementado via `App\Services\DashboardInsights` (injeta `PublicAccessLogger`),
> exposto no render de `/dashboard` como prop `insights` (null no dashboard de
> plataforma) e renderizado em `Dashboard.vue`.

## 6. Embed de mapa da igreja gerado a partir do endereço — ✅ concluído

- [x] Ao salvar/atualizar o endereço, gera automaticamente um `map_embed` OSM
      vinculado às coordenadas (`buildOpenStreetMapEmbed`), persistido no setting.
- [x] Se o `map_embed` for de outro serviço (ex.: Google Maps), **não é
      sobrescrito** na atualização (`isOpenStreetMapEmbed` decide; embed submetido
      não-OSM e embed existente não-OSM são preservados).
- [x] Embed exibido na home pública (já havia iframe; agora persistido).
- [x] Botão "Como chegar" na home (`directionsUrl`) abrindo rota em apps
      externos (Google Maps dir API a partir de coordenadas ou endereço).
- [x] Teste `ChurchMapEmbedTest` (3/3) dos helpers + Pint.

---

## 7. Customização do portal da church (header, seções da home, footer, CSS e herança) — ✅ concluído

Permitir que a liderança da igreja configure detalhadamente a apresentação do portal público.

- [x] **Menu superior personalizável**: configurar quais links e módulos aparecem na barra superior do portal da igreja (substituindo a lista fixa atual).
- [x] **Seções e layout da Home**:
      - Seleção de blocos visíveis (banners, eventos, notícias/posts, grupos, ministrações/mídias, versículo, mapa).
      - Opção de layout: coluna única ou duas colunas (layout atual).
- [x] **Customização do rodapé (footer)**: personalização de textos, links institucionais e informações de contato adicionais.
- [x] **CSS personalizado**: campo para inserção de CSS customizado sanitizado e injetado no portal da igreja.
- [x] **Herança hierárquica (churches inferiores)**: marcador booleano para definir se as configurações de layout, menu, footer e CSS devem ser propagadas automaticamente para as congregações/filiais subordinadas na rede.
- [x] Testes de feature, permissões e validação de segurança (`tests/Feature/ChurchPortalSettingsTest.php`).

## 8. Definição de Storage próprio da church nas configurações (SFTP, S3, R2, MinIO, B2, Supabase, OneDrive, Google Drive, Padrão) e herança de rede — ✅ concluído

Permitir que a igreja defina um provedor de armazenamento (storage) próprio para salvamento de mídias, transmissões, gravações, livros, anexos e demais conteúdos enviados ou gerados na igreja e em suas filiais.

- [x] **Drivers suportados**:
      - **Padrão**: fallback para o storage default do sistema / plataforma quando nenhum provedor customizado estiver ativo.
      - **S3 e compatíveis**: AWS S3, Cloudflare R2, MinIO, Supabase Storage, Backblaze B2 (endpoint customizado, bucket, região, key/secret, path style, CDN URL).
      - **SFTP / FTP**: host, porta, usuário, senha ou chave privada, diretório raiz (`root`), modo passivo e SSL.
      - **OneDrive**: integração OAuth2 / Graph API para armazenamento de arquivos e mídias.
      - **Google Drive**: integração Google Drive API v3 (OAuth2 Client ID/Secret e Refresh Token).
- [x] **Interface de configuração e teste de conexão**:
      - Seção dedicada no painel de configurações da church (`/dashboard/configuracoes-church` / `/dashboard/church-settings`).
      - Formulário reativo com campos específicos por driver selecionado e indicação de herança da matriz.
      - Ação de teste de conexão em tempo real (`POST /dashboard/church-settings/test-storage`) com validação imediata e feedback de sucesso/erro.
- [x] **Herança hierárquica na rede**:
      - Marcador booleano `allow_branches` para propagar automaticamente o storage da igreja para suas filiais/congregações na rede.
      - Filiais com storage próprio ativo têm precedência sobre a configuração herdada.
- [x] **Resolução dinâmica de disco/filesystem**:
      - `ChurchStorageManager` para resolver o storage ativo (próprio ou herdado da matriz) e instanciar/registrar o disco Flysystem sob demanda.
      - Roteamento transparente das operações de upload de mídias (`UploadsMedia`, `MediaController`) e entrega segura de arquivos via token (`/d/{token}`).
- [x] **Segurança e Criptografia**:
      - Credenciais e segredos (`secret`, `password`, `private_key`, `client_secret`, `refresh_token`) criptografados em repouso com `APP_KEY` (`encrypted:array`).
      - Ocultação dos segredos no frontend com método `publicConfig()` (`has_secret`, `has_password`, etc.).
      - Atualizações parciais preservam as senhas e segredos existentes sem forçar reentrada.
- [x] **Internacionalização e Testes**:
      - Chaves completas em português, inglês e espanhol (`lang/pt/settings.php`, `lang/en/settings.php`, `lang/es/settings.php`, `resources/js/locales/*.json`).
      - Testes de Feature (`tests/Feature/ChurchStorageSettingsTest.php`) e testes de frontend (80/80 passando).

## 9. Integração com gateways de pagamento — ✅ concluído

Integrar provedores de pagamento para processamento online de dízimos/ofertas, inscrições em eventos e vendas de produtos.

- [x] Gateways suportados inicialmente: **Stripe**, **PayPal**, **Asaas** e **PagSeguro**.
- [x] Armazenamento seguro de credenciais e chaves de API por igreja (chaves criptografadas no banco via cast `encrypted:array`).
- [x] Endpoint unificado de webhook (`/api/webhooks/payments/{church}/{provider}`) para confirmação e conciliação de transações (cartão de crédito, Pix, boleto).
- [x] Integração com o módulo de Tesouraria para baixa automática de doações processadas por gateway.
- [x] Testes de integração (mocks de API e webhooks).

## 10. Sistema de loja para venda de produtos da church — ✅ concluído

Módulo para comercialização de itens da igreja (livros, camisetas, materiais de estudo, ingressos físicos, etc.).

- [x] Modelagem de dados: `StoreProduct`, imagens, variações, categorias de produto.
- [x] Preço normal e **preço promocional** (com toggle para ativar/desativar promoção).
- [x] **Controle de estoque**: quantidade disponível, baixa automática na compra aprovada e devolução em caso de cancelamento.
- [x] **Limite de compra por documento**: trava opcional configurável por produto limitando o número de unidades adquiridas por CPF/documento.
- [x] **Reserva temporária de estoque**: retenção de itens no checkout durante o fluxo de pagamento com expiração (TTL de 15 min) para evitar concorrência e venda de itens esgotados.
- [x] Vitrine pública no portal (`/{locale}/store`) e checkout integrado aos gateways de pagamento.
- [x] Painel administrativo de pedidos e gestão de estoque (`/dashboard/store`).
- [x] Testes de feature (estoque concorrente, expiração de reserva, limites por documento).

## 11. Sistema de cupons de desconto (loja e eventos) — ✅ concluído

Mecanismo flexível de cupons promocionais ou isenções aplicável a itens da loja e inscrições de eventos.

- [x] Aplicação unificada: suporte a cupons tanto na compra de produtos da loja quanto em inscrições de eventos (`POST /api/coupons/validate`).
- [x] Tipos de desconto: percentual (%), valor fixo monetário ou isenção total (100% gratuito).
- [x] Regras e restrições de uso:
      - Limite máximo de utilizações global ou por usuário/documento.
      - Período de vigência: data de início e término, ou validade indeterminada (ilimitado/sem expiração).
- [x] Controle de acesso para criação: restrito a usuários do financeiro (`treasurer`), líderes (`leader`), pastores (`church_leader`) e administradores (`system`).
- [x] Transparência contábil e auditoria:
      - Em casos de 100% de desconto, explicita no checkout, comprovante e pedido que o valor foi R$ 0,00 (`is_full_exemption`).
      - Destaca o percentual efetivo e valor nominal reduzido no detalhamento do pedido e na tela de cupons.
- [x] Testes de feature (regras de validação, expiração, aplicação cruzada loja/evento, permissões).

## 17. Blog próprio do Portal e Postagens em Redes Sociais da Plataforma — 📋 planejado

Espaço editorial do Portal principal para publicar novidades, comunicados e atualizações do aplicativo, com envio simultâneo para as redes sociais oficiais da plataforma.

- [ ] Blog público no Portal (`/{locale}/blog` e `/{locale}/blog/{slug}`) para anúncios de versões e novidades do app.
- [ ] Painel administrativo exclusivo para `system` criar e gerenciar postagens do portal.
- [ ] Conexão das contas oficiais de Instagram/Facebook no escopo do portal (sem vincular a uma church) para publicação simultânea.
- [ ] Testes de feature + frontend + atualização de traduções (`pt`/`en`/`es`).

## 18. Novos cargos e sistema granular de permissões por setor — 📋 planejado

Expandir o modelo de cargos além dos papéis atuais, permitindo que pastores criem/atribuam funções específicas por ministério/setor (ex.: Secretaria, Diaconato, Ministério Infantil, Louvor, Suporte, Financeiro) com permissões granulares por módulo.

- [ ] Matriz de permissões granulares por módulo (Posts, Eventos, Galeria, Kids, Salas, Lojinha, Cupons, Tesouraria, WhatsApp, Lives, Redes Sociais).
- [ ] Gestão de setores/departamentos com delegação controlada pelo pastor (`church_leader`).
- [ ] Integração direta com o controle de acesso de instâncias de WhatsApp por setor.

## 12. Check-in Kids e check-in facial opcional (eventos e salas) — ✅ concluído

Fluxo dedicado para ministério infantil com segurança na entrega e retirada das crianças via reconhecimento facial, além de expansão opcional para demais eventos e salas.

- [x] **Cadastro e captura facial**: `KidsChild`, `KidsGuardian` e `FaceProfile` com armazenamento criptografado (`encrypted:array`) de descritores faciais e consentimento LGPD (`consent_given_at`).
- [x] **Check-in rápido por reconhecimento facial**: identificação via `FaceMatcher` (`POST /api/kids-checkin/identify`) retornando os candidatos mais próximos para **confirmação prévia por um dos tutores** antes de efetivar o check-in.
- [x] **Check-in do responsável pela retirada**: vínculo de `expected_pickup_guardian_id` e geração de `pickup_code` no momento da entrada (`KidsCheckin`).
- [x] **Liberação (check-out) segura**: validação facial do responsável na saída (`POST /api/kids-checkin/{kidsCheckin}/check-out`) comparando com os responsáveis autorizados da criança ou confirmação manual pelo tutor.
- [x] **Check-in fácil opcional em outros eventos e salas**: campo `facial_checkin_enabled` em `Event` e `Classroom` + endpoints `POST /api/events/{event}/facial-checkin` e `POST /api/classrooms/{classroom}/facial-checkin`.
- [x] Painel `Admin/KidsCheckin.vue` e testes de feature (`tests/Feature/KidsCheckinTest.php`).

## 13. Retransmissão de lives (simulcast / multistream) — ✅ concluído

Permitir que uma transmissão iniciada na church seja retransmitida simultaneamente para outros aplicativos/plataformas (YouTube, Facebook, Instagram, Twitch ou destino RTMP/RTMPS personalizado).

- [x] **Configuração de destinos por igreja**: cadastro de alvos de retransmissão (`LiveRestreamTarget`) com URL RTMP/RTMPS, stream key criptografada e toggle ativo/inativo, limitado a **no máximo 2 retransmissões simultâneas por live** para mitigar uso de rede e hardware.
- [x] **Integração com o nó de mídia (MediaMTX + FFmpeg)**: disparo automático de relay via `runOnReady` usando FFmpeg `tee` muxer (`-c copy`, sem re-encoding) ao iniciar a transmissão no MediaMTX, com atualização dinâmica via `patchPath`.
- [x] **Controle e gerenciamento no painel**: modal de destinos em `Admin/LiveStreams.vue` (presets de plataforma e chaves mascaradas) e seleção de até 2 destinos na criação ou durante a live.
- [x] Segurança (chaves criptografadas com `encrypted` e ocultas na UI após salvas) e testes de feature (`tests/Feature/LiveRestreamTargetTest.php`).

> Nota de ambiente: `vendor/` ausente nesta máquina; validação feita via `php -l` em todos os arquivos PHP e `npm run test:frontend` (80/80). Rodar `php artisan migrate`, `php artisan test --filter=LiveRestreamTarget` e `vendor/bin/pint --dirty` no ambiente com dependências PHP instaladas.

## 14. Integração com WhatsApp (Evolution Go) e central de atendimento — ✅ concluído

Permitir que cada church conecte seu próprio número de WhatsApp via **Evolution Go**, alimentando uma central interna de atendimento multiusuário (inspirada no SZ.chat) com compartilhamento entre múltiplos cargos.

- [x] **Gestão de instâncias por igreja**: `WhatsappInstance` + `EvolutionGoClient` (criação de instância, QR Code, status de conexão, webhook `POST /api/webhooks/evolution-go/{instanceName}` e token criptografado).
- [x] **Central interna de atendimento (estilo SZ.chat)**:
      - Painel `Admin/WhatsappInbox.vue` com filas (`open`, `in_progress`, `closed`), contador de não lidas, histórico de mensagens e notas internas (`internal_note`).
      - Envio e recebimento de mensagens via Evolution Go (`WhatsappTicket`, `WhatsappMessage`).
- [x] **Compartilhamento entre múltiplos cargos e transferência**:
      - Configuração de `allowed_roles` por igreja para compartilhar o acesso à central com múltiplos cargos.
      - Ações de **assumir conversa** (`assume`), **encaminhar/transferir** (`forward`) para outro usuário da igreja ou cargo/setor com nota interna de transferência e encerramento (`close`).
- [x] Testes de feature (`tests/Feature/WhatsappInboxTest.php`).

## 15. Integração com Instagram e Facebook (Meta Graph API) — ✅ concluído

Integrar páginas do Facebook e contas profissionais do Instagram por church para criar, acompanhar e gerenciar postagens diretamente pelo painel, com publicação simultânea no app.

- [x] **Controle de acesso restrito**: acesso exclusivo para **pastores (`church_leader`) e equipe de mídia (`media`)** da igreja (além de `system` no escopo administrativo).
- [x] **Conexão OAuth2 (Meta Graph API)**: fluxo de autenticação (`SocialIntegrationController` + `MetaGraphClient`) para vincular Página do Facebook e conta Instagram Business/Creator à church (`SocialAccount`), com armazenamento criptografado de tokens.
- [x] **Publicação simultânea (App + Facebook + Instagram) e Galeria**:
      - Compositor em `Posts/Form.vue` + `PostController::store` + `QueuePostSocialPublications` permitindo selecionar **App**, **Facebook** e **Instagram** simultaneamente (com envio assíncrono via `PublishPostToMetaJob`).
      - Fotos enviadas na publicação são registradas como `Media` com `gallery = true` para aparecerem automaticamente na galeria da igreja.
      - Rastreamento por canal (`SocialPostPublication`) + categoria `"Redes Sociais"` (`slug: social-media`) aplicada automaticamente quando selecionada.
- [x] **Acompanhamento e gerenciamento**: painel `Admin/SocialMedia.vue` com listagem de publicações, atualização de métricas (curtidas, comentários, compartilhamentos), reenvio de falhas e exclusão.
- [x] Testes de feature (`tests/Feature/SocialMediaIntegrationTest.php`) com mocks HTTP.

> Nota de ambiente: `vendor/` ausente nesta máquina; validação feita via `php -l` em todos os arquivos PHP e `npm run test:frontend` (80/80). Rodar `php artisan migrate`, `php artisan test --compact --filter=SocialMediaIntegration` e `vendor/bin/pint --dirty --format agent` no ambiente com dependências PHP instaladas.

## 16. Evolução de UX/UI, Portal, Formulários de Salas, Rede de Igrejas e Cota de Storage — 🚧 em andamento (base concluída)

Pacote de melhorias estruturais de interface, fluxos internos, segmentação de conteúdo e governança de armazenamento.

- [x] **UX/UI da Dashboard, Tabelas e Modais**:
      - Criado componente padronizado `AdminDataTable.vue` (busca, ordenação por coluna, skeleton loading, estados vazios e ações).
      - Refinado `AppModal.vue` (bordas semânticas por `intent`, header/footer separados, sombra e tipografia consistentes).
      - Atualizada a sidebar (`AppSidebar.vue`) com os novos módulos (Check-in Kids, Instagram & Facebook, Central WhatsApp) respeitando as permissões por cargo.
- [ ] **Layouts dinâmicos do acesso público, widgets e atualização do portal** (fase 2 de refinamento visual).
- [ ] **Fluxos dos chats internos** (fase 2 de refinamento visual).
- [x] **Separação de formulários (Eventos vs. Questionários/Provas de Salas)**:
      - Adicionado `FormKind` (`form` vs `quiz`), campos `passing_score`, `show_correct_answers`, `classroom_id` em `forms` e `score`/`max_score`/`percentage`/`passed`/`grading_details` em `form_responses`.
      - Implementado `QuizGrader` para correção automática de provas/desafios de salas e filtro `?kind=form|quiz` em `FormController`.
- [ ] **Fluxo entre churches filiais e matrizes** (fase 2 de refinamento visual).
- [x] **Escopo denominacional**:
      - Removidas referências a igrejas católicas (`Católica` no `InitialCommunitySeeder`, `parish` e `priest` em `config/terminology.php` e `lang/*/terminology.php`), mantendo foco em igrejas cristãs/protestantes e evangélicas.
- [x] **Limite de 2 GB no storage público e revisão dos drivers de storage**:
      - Implementada trava de **2 GB** no storage público em `ChurchStorageManager::ensureWithinPublicQuota()` (aplicada em `MediaController` e `QueuePostSocialPublications`) + barra visual de cota em `Admin/Branding.vue`.
      - Acima de 2 GB exige storage próprio (**FTP/SFTP, OneDrive, Google Drive, Supabase, R2, S3 e MinIO**).
- [x] Testes de feature (`tests/Feature/StorageQuotaAndQuizFormsTest.php`) + frontend (80/80).

## 17. Atendimento inicial por IA no WhatsApp e provedores OpenAI-compatíveis — ✅ concluído

Automatizar o primeiro contato em cada número de WhatsApp conectado e expandir o provedor de IA para qualquer API compatível com o padrão OpenAI.

- [x] **Atendimento inicial por IA (por instância WhatsApp)**:
      - Campos `ai_enabled` (desativado por padrão) e `ai_guide` em `whatsapp_instances`, além de `ai_paused` e `human_requested` em `whatsapp_tickets`.
      - `WhatsappAiResponder` responde com base nas informações públicas da church + guia customizado do número.
      - Interrupção automática quando um humano assume, quando o contato pede para falar com um humano ou quando envia áudio/mídia (exibindo selo **"Humano solicitado"** na central).
- [x] **Provedor de IA compatível com OpenAI API**:
      - Adicionado `openai_compatible` em `config/services.php` (`IA_COMPATIBLE_URL`, `IA_COMPATIBLE_TOKEN`, `IA_COMPATIBLE_MODEL`, `IA_COMPATIBLE_MODELS_URL`), compatível com FreeLLMApi, OpenRouter, Ollama e similares; fica desativado quando nenhum provedor está configurado.
- [x] Testes de feature (`tests/Feature/WhatsappAiResponderTest.php`).

## 18. Cargos dinâmicos e permissões granulares por igreja (com reflexão Matriz -> Filiais) — ✅ concluído

- [x] Modelo `ChurchRole` + migration `church_roles` e `user_profiles.church_role_id`.
- [x] Catálogo granular `ChurchPermission` cobrindo dashboard, postagens, mídia/lives/redes sociais, eventos/formulários/grupos, salas/check-in kids, WhatsApp, loja/cupons, tesouraria/pagamentos, configurações da igreja por seção e usuários/cargos.
- [x] `ChurchPermissionResolver` com herança automática Matriz -> Filiais (`ChurchNetworkService::ancestorIds`), isolamento anti-bypass entre igrejas sem vínculo e proteção estrita de `SYSTEM`/`SUPERADMIN`.
- [x] Middleware `church.permission`, tela `Admin/Roles.vue`, atribuição em `Admin/UserManagement.vue` e `AppSidebar.vue` 100% dinâmico via `permissions.grants`.
