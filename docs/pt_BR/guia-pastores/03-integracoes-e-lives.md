# 03. Armazenamento Próprio, WhatsApp, Redes Sociais e Lives

Este guia ensina a configurar os recursos avançados da plataforma.

---

## 1. Armazenamento de Arquivos (Limite de 2 GB e Storage Próprio)

Toda igreja recebe **2 GB gratuitos** no armazenamento compartilhado da plataforma (imagens e vídeos já são compactados automaticamente para render mais).

Quando a igreja se aproximar de 2 GB — ou desejar guardar seus arquivos em nuvem própria — acesse **Configurações da Igreja → Armazenamento** e escolha um dos provedores suportados:

- **S3 / Cloudflare R2 / MinIO / Silo** (recomendado para melhor desempenho e baixo custo)
- **Supabase Storage**
- **Google Drive** ou **OneDrive**
- **FTP / SFTP**

Informe as credenciais do provedor escolhido, salve e teste o envio de uma imagem.

---

## 2. Central de WhatsApp Compartilhado (Evolution Go + IA)

A central de WhatsApp permite que a igreja conecte **um ou mais números** (por exemplo: Secretaria, Aconselhamento, Ministério Infantil) e atenda em equipe sem perder o controle.

### 2.1. Conectando um número de WhatsApp

1. Acesse **WhatsApp** no menu da dashboard (disponível para Pastores/Admins).
2. Clique em **Nova Instância / Conectar WhatsApp** e dê um nome (ex.: *Secretaria*).
3. Defina quem pode acessar esse número:
   - Por **nível mínimo de acesso** (sempre acima de membro), e/ou
   - Por **grupo específico de usuários**.
4. Leia o **QR Code** no aplicativo do WhatsApp do celular da igreja (*Aparelhos conectados → Conectar aparelho*).

> [!NOTE]
> Administradores com perfil **Sistema (`system`)** têm acesso direto ao painel técnico **Evolution Go Manager** pelo menu lateral (`/manager/evolution`) para manutenção avançada das instâncias.

### 2.2. Fluxo de atendimento em equipe (sem respostas duplicadas)

- Quando uma nova mensagem chega, ela aparece em tempo real (via WebSocket) na fila do número correspondente.
- **Apenas um operador por vez** pode responder a uma conversa: clique em **Assumir conversa** para iniciar o atendimento.
- Enquanto você estiver responsável pela conversa, outros usuários da equipe veem quem está atendendo e não conseguem enviar mensagens concorrentes.
- Para passar o atendimento adiante, clique em **Transferir** (escolhendo outro membro da equipe) ou **Liberar conversa**.

### 2.3. Atendimento inicial por Inteligência Artificial (opcional)

Na configuração de cada número de WhatsApp você pode ativar o **Atendimento Inicial por IA** (vem desativado por padrão):

1. Ative a opção **Atendimento inicial por IA**.
2. Preencha o **Guia / Instruções do número** com horários de cultos, endereço, eventos recorrentes e tom de voz desejado. A IA também usa automaticamente as informações públicas da igreja.
3. **Quando a IA para de responder automaticamente**:
   - Assim que um humano da equipe **assume a conversa**;
   - Quando o contato **pede para falar com um humano**;
   - Quando o contato envia **áudio, foto, vídeo ou documento** — nesses casos a conversa é marcada com o aviso de **Atendimento humano solicitado**.

---

## 3. Integração com Instagram e Facebook

Apenas **Pastores** e a **Equipe de Mídia** têm acesso a este módulo.

1. Acesse **Redes Sociais** na dashboard.
2. Conecte a **Página do Facebook** e a **Conta Comercial/Criador do Instagram** vinculada.
3. A partir daí, você pode:
   - Criar uma postagem e marcar **Publicar simultaneamente no App, Facebook e Instagram**;
   - Acompanhar o status das publicações enviadas;
   - As fotos publicadas nas redes também ficam disponíveis na galeria do app sob a categoria de redes sociais.

---

## 4. Transmissões ao Vivo (Lives e Retransmissão)

Acesse **Transmissões ao Vivo (Lives)** na dashboard (disponível para Pastores e Mídia):

### 4.1. Iniciando uma Live no App

1. Clique em **Nova Transmissão**, informe título, descrição e capa.
2. A plataforma gera a **URL RTMP** e a **Chave de Transmissão (Stream Key)**.
3. No **OBS Studio** (ou software de transmissão da igreja):
   - Vá em *Configurações → Transmissão → Serviço: Personalizado*;
   - Cole a **URL do Servidor** e a **Chave de Transmissão**;
   - Clique em **Iniciar Transmissão**.
4. O player ao vivo aparece automaticamente no portal da igreja com chat em tempo real via WebSocket, e a gravação é compactada automaticamente ao término.

### 4.2. Retransmissão simultânea (Multistream)

Para alcançar membros também em outras plataformas sem sobrecarregar o link da igreja:

1. Na configuração da live, clique em **Adicionar destino de retransmissão** (até **2 destinos simultâneos** por live — por exemplo, **YouTube** + **Facebook** ou **Instagram**).
2. Informe o endereço RTMP e a chave da plataforma de destino.
3. Ao iniciar a transmissão no OBS para o Nossa Casa, o servidor replica automaticamente o sinal para os destinos configurados.

---

Voltar ao [Índice do Guia para Pastores e Organizadores](README.md)
