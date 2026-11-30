# Vendas Águia — Assistente de Vendas com IA

> Agente de vendas B2B no WhatsApp, integrado ao ERP SuasVendas e alimentado pelo Google Gemini.

---

## O que é

**Vendas Águia** é um agente de IA que atende clientes diretamente no WhatsApp como se fosse um vendedor humano. Consulta estoque em tempo real, encontra clientes pelo CNPJ/CPF, cadastra novos leads e fecha pedidos completos — tudo dentro da conversa, sem intervenção humana.

O sistema nasceu para distribuidoras B2B que usam o ERP **SuasVendas** e precisam escalar o atendimento sem contratar mais vendedores.

---

## Como funciona

```
Cliente (WhatsApp)
       ↓ mensagem
Evolution API (WhatsApp Gateway)
       ↓ POST webhook
whatsapp_webhook.php
       ↓
GeminiClient.php  ←→  AiTools.php  ←→  SuasVendasApi.php
       |                    |                    |
  Google Gemini        MySQL local          ERP na nuvem
       ↓
Resposta enviada de volta via Evolution API
```

**Fluxo de uma venda típica:**

1. Cliente manda "Boa tarde, quero cimento Portland"
2. Gemini decide chamar a tool `buscar_produtos("cimento portland")`
3. AiTools busca no MySQL local — se achar, envia as fotos via Evolution API e devolve lista de produtos para o Gemini
4. Gemini responde com os produtos e pergunta qual o cliente quer
5. Cliente confirma o pedido → Gemini chama `buscar_cliente_por_cpf_cnpj` para validar o cadastro
6. Se necessário, chama `cadastrar_cliente` para criar na API do SuasVendas
7. Por fim, chama `criar_pedido` → pedido oficial gravado no ERP
8. Gemini confirma o número do pedido para o cliente

---

## Tecnologias

| Camada | Tecnologia |
|---|---|
| Linguagem | PHP 8.2 |
| Banco de dados | MySQL 5.7+ / MariaDB |
| IA / LLM | Google Gemini (via `generativelanguage.googleapis.com`) |
| WhatsApp Gateway | [Evolution API](https://github.com/EvolutionAPI/evolution-api) |
| ERP | [SuasVendas](https://suasvendas.com) API v2 |
| Frontend (landing) | Tailwind CSS (CDN) |
| Painel Admin | Bootstrap 5 (CDN) |
| Servidor | Apache (PHP + mod_rewrite) ou Nginx + PHP-FPM |

---

## Estrutura de Arquivos

```
vendasaguia/
│
├── index.php                        # Landing page pública
├── whatsapp_webhook.php             # Ponto de entrada — webhook da Evolution API
├── config.php                       # Configuração central (lê config.local.php ou env vars)
├── auth.php                         # Proteção por senha para o painel admin
├── database_struct.sql              # Schema completo do banco
├── config.local.php.example         # Template de credenciais (nunca commitar o real)
│
├── src/                             # Classes PHP (bloqueadas para acesso HTTP direto)
│   ├── GeminiClient.php             # Loop de function calling + sanitização de histórico
│   ├── AiTools.php                  # Ferramentas do agente (busca, pedido, cliente) + RAG
│   ├── EmbeddingClient.php          # Vetorização via text-embedding-004 + cosine similarity
│   ├── ChatRepository.php           # Histórico de conversas no MySQL
│   └── SuasVendasApi.php            # Wrapper da API REST do SuasVendas v2
│
├── admin/                           # Painel de administração (protegido por auth.php)
│   ├── config.php                   # Configuração de Evolution API, Gemini key, system prompt
│   ├── interface.php                # Interface de testes e criação de pedidos
│   ├── monitor.php                  # Monitor em tempo real das chamadas de IA
│   ├── logs.php                     # Endpoint JSON dos eventos de IA (para monitor.php)
│   ├── ajax.php                     # Endpoints AJAX da interface (busca, clientes, pedidos)
│   ├── stream.php                   # Streaming SSE via streamGenerateContent do Gemini
│   └── clear_history.php            # Limpa histórico de conversa por número
│
├── scripts/                         # Scripts de manutenção (protegidos por auth.php)
│   ├── sync_products.php            # Sincroniza produtos do SuasVendas → MySQL local
│   ├── sync_clientes.php            # Sincroniza clientes do SuasVendas → MySQL local
│   └── generate_embeddings.php      # Gera vetores semânticos para produtos (RAG)
│
├── docs/                            # Documentação de referência (bloqueada para HTTP)
│   └── Evolution_API.json           # Schema da API da Evolution API
│
├── logs/                            # Logs de operação (bloqueados para acesso HTTP)
│   ├── ai_events.jsonl              # Eventos do Gemini (tool calls, respostas)
│   ├── webhook_errors.log           # Erros do webhook
│   ├── webhook_log.txt              # Log geral de requisições
│   ├── webhook_out.log              # Log de envios para a Evolution API
│   └── conversation_log.txt         # Histórico legível de conversas
│
├── .htaccess                        # Bloqueia HTTP para src/, docs/, logs/, .sql, .log
└── .gitignore
```

---

## Ferramentas (Function Calling)

O Gemini tem acesso a 4 ferramentas que ele decide quando usar:

### `buscar_produtos(termo_busca)`
- Busca multi-palavra no MySQL local (AND entre palavras)
- Se encontrar muitos resultados (>10): retorna 3 exemplos e pede refinamento
- Envia automaticamente as fotos dos produtos via Evolution API antes de responder
- Fallback: busca direto na API do SuasVendas se o banco local não tiver

### `buscar_cliente_por_cpf_cnpj(documento)`
- Busca primeiro no MySQL local (cache) — mais rápido
- Se não achar, tenta múltiplas estratégias na API SuasVendas (vários campos/formatos)
- Ao encontrar na API, salva no banco local automaticamente para futuras consultas

### `cadastrar_cliente(nome, documento, telefone, email?, endereco?)`
- Cria o cliente na API SuasVendas com os dados coletados na conversa
- Salva no banco local para cache imediato

### `criar_pedido(id_cliente, itens[], observacao?)`
- Cria o cabeçalho do pedido no SuasVendas (status AB, comissão zerada)
- Adiciona cada item buscando o produto por código (local → API fallback)
- Registra tudo na tabela `pedidos_logs` para auditoria
- Suporta múltiplos itens em um único pedido

---

## Banco de Dados

Tabelas criadas pelo `database_struct.sql`:

| Tabela | Função |
|---|---|
| `produtos` | Cache de produtos sincronizados do SuasVendas. Índice FULLTEXT para busca rápida |
| `clientes` | Cache de clientes. Índice no campo `cnpj_cpf` |
| `chat_history` | Histórico completo de conversas por número (JID). Armazena partes do Gemini como JSON |
| `config_ai` | Configurações dinâmicas: URLs, keys, model, system prompt |
| `pedidos_logs` | Auditoria de pedidos tentados/criados pela IA |
| `rate_limit` | Controle anti-spam por número (máx 10 mensagens/minuto) |

---

## Setup

### 1. Banco de Dados
```sql
-- Crie o banco e execute o schema
CREATE DATABASE vendasaguia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vendasaguia;
SOURCE database_struct.sql;
```

### 2. Configuração
```bash
cp config.local.php.example config.local.php
# Edite config.local.php com suas credenciais reais
```

Variáveis necessárias:

| Variável | Descrição |
|---|---|
| `DB_HOST` / `DB_USER` / `DB_PASS` / `DB_NAME` | Conexão MySQL |
| `SV_TOKEN` | Token de acesso à API SuasVendas |
| `SV_CLIENTE_HEADER` | Header de cliente da API SuasVendas |
| `SYS_PASSWORD` | Senha de acesso ao painel admin |
| `WEBHOOK_SECRET` | (Opcional) Token para autenticar chamadas do webhook |

### 3. Configuração via Painel Admin
Acesse `admin/config.php` com a senha definida em `SYS_PASSWORD` e preencha:
- URL e Key da Evolution API
- Nome da instância WhatsApp
- Gemini API Key
- Modelo Gemini (padrão: `gemini-2.0-flash`)
- System Prompt (personalidade e regras da IA)

### 4. Configurar o Webhook na Evolution API
No painel da Evolution API, configure o webhook apontando para:
```
https://seudominio.com.br/whatsapp_webhook.php
```

### 5. Sincronizar Produtos e Clientes
```bash
# Execute manualmente ou agende via cron
php scripts/sync_products.php
php scripts/sync_clientes.php
```

Recomendado: agendar `sync_products.php` diariamente para manter preços e estoque atualizados.

```
# crontab -e
0 6 * * * php /var/www/html/vendasaguia/scripts/sync_products.php
```

---

## Segurança

- **Credenciais**: Nunca ficam no repositório. Ficam em `config.local.php` (gitignored) ou variáveis de ambiente
- **Admin**: Protegido por senha de sessão (`auth.php`). CSRF token em todos os formulários
- **Webhook**: Suporte a `WEBHOOK_SECRET` para validar que as chamadas vêm da Evolution API
- **SQL Injection**: Prepared statements em todas as operações críticas (admin, histórico de chat)
- **Rate Limiting**: Tabela `rate_limit` limita 10 mensagens/minuto por número
- **Logs**: Pasta `logs/` bloqueada para acesso público via `.htaccess`. Scripts de setup bloqueados também
- **Grupos**: Mensagens de grupos (`@g.us`) são ignoradas automaticamente

---

## Personalização

### Trocar o modelo Gemini
No painel admin, selecione o modelo. Modelos disponíveis:

| Modelo | Uso ideal |
|---|---|
| `gemini-2.0-flash` | Padrão — rápido, barato, bom para vendas |
| `gemini-2.5-flash` | Melhor custo-benefício com raciocínio |
| `gemini-2.5-pro` | Respostas mais elaboradas, contexto maior |

### Personalizar a IA
O **System Prompt** no painel admin define a personalidade, o tom e as regras do agente. Boas práticas:
- Nome e segmento da empresa
- Tom de voz (formal/informal)
- Produtos que não vende
- Regras sobre o que confirmar antes de criar pedido
- Horário de atendimento humano

### Adicionar novas ferramentas
1. Adicione o método `tool_nova_ferramenta($args)` em `AiTools.php`
2. Registre o schema JSON em `getToolsDeclarations()`
3. Adicione o `case` no `executeTool()`

---

## AI Engineering avançado

### RAG — Busca Semântica Híbrida

A busca de produtos usa dois estágios:

1. **FULLTEXT** (MySQL) traz até 50 candidatos por palavras-chave
2. **Embedding** (`text-embedding-004`, 768 dimensões) vetoriza o termo do cliente
3. **Cosine similarity** re-ranqueia por relevância semântica — top 10

Quando o FULLTEXT retorna vazio (ex: "material pra laje" sem a palavra "cimento"), o sistema cai num **fallback semântico puro**: varre todos os produtos com vetor armazenado e retorna os 10 mais próximos por cosine similarity.

> Atenção: o fallback semântico requer que `generate_embeddings.php` tenha sido executado. Sem vetores no banco, a busca usa apenas palavras-chave.

**Setup do RAG:**
```bash
php scripts/sync_products.php       # 1. Sincroniza produtos do ERP
php scripts/generate_embeddings.php # 2. Gera vetores (~1 min para 1000 produtos)
# 3. Busca semântica ativa automaticamente no webhook
```

### Sinais de Satisfação (Feedback Detection)

Detecta satisfação via palavras-chave e emojis na mensagem do cliente:
- 👍 / "obrigado" / "perfeito" → grava `positive` em `avaliacoes_ia`
- 👎 / "errado" / "não era isso" → grava `negative`

Não é um sistema de evals automático — é detecção de sinais de feedback do usuário para acompanhamento manual.

```sql
SELECT rating, COUNT(*) AS total, DATE(criado_em) AS data
FROM avaliacoes_ia GROUP BY rating, DATE(criado_em) ORDER BY data DESC;
```

### Streaming SSE (interface web)

`admin/stream.php` usa `streamGenerateContent` do Gemini — tokens chegam em tempo real via Server-Sent Events. Disponível para uso na interface administrativa.

```javascript
const es = new EventSource('/admin/stream.php?pergunta=' + encodeURIComponent(q));
es.addEventListener('token', e => { output.textContent += JSON.parse(e.data).text; });
es.addEventListener('done',  () => es.close());
```

---

## Requisitos do Servidor

- PHP 8.1+
- Extensões: `mysqli`, `curl`, `json`, `mbstring`
- MySQL 5.7+ ou MariaDB 10.3+
- Apache com `mod_rewrite` (ou Nginx com `try_files`)
- HTTPS obrigatório (a Evolution API só envia webhooks para HTTPS)

---

## Licença

Projeto privado — Águia Vendas & Tecnologia © 2026
