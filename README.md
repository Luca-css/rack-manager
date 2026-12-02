# rack-manager

DCIM simplificado em PHP + MySQL para inventariar racks, ativos e cabos de datacenter, com diagrama visual de ocupação por U.

![CI](https://github.com/Luca-css/rack-manager/actions/workflows/ci.yml/badge.svg)
![PHP](https://img.shields.io/badge/PHP-8.2%20%7C%208.3-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-00d4ff)

## Visão geral

O **rack-manager** é uma aplicação web leve, sem framework, para documentar a infraestrutura física de um datacenter: quais racks existem, quais equipamentos ocupam cada posição (U) e como eles estão interligados. As páginas são renderizadas em PHP e as operações de escrita passam por uma pequena API JSON (`api.php`).

## Funcionalidades

- **Dashboard** com total de racks, ativos em operação, ocupação geral (%), U livres, ativos em manutenção e descomissionados, além dos últimos ativos cadastrados.
- **Racks**: listagem em cards com ocupação por rack, filtro por nome/sala e cadastro/edição via modal.
- **Diagrama do rack** (`rack-view.php`): mapa visual U a U, com equipamentos de múltiplos U, cores por tipo e painel de detalhes do ativo selecionado.
- **Ativos**: CRUD de servidores, switches, PDUs, patch panels, firewalls, storages e KVMs, com busca e filtros por rack, tipo e status.
- **Cabos**: registro de conexões entre ativos (portas, tipo de cabo, cor e comprimento).
- **API JSON** para consulta e manutenção dos dados.
- Tema escuro responsivo.

## Arquitetura

```
Navegador ──► páginas PHP (index, racks, rack-view, assets, cables) ──► db.php (PDO) ──► MySQL
    │
    └── fetch() JSON ──► api.php ──► Validator (src/) ──► db.php (PDO, prepared statements)
```

- **Páginas** consultam o banco via `db.php` e renderizam HTML com escape centralizado (`Html::e`).
- **`api.php`** recebe JSON, valida com `Validator` e grava com prepared statements.
- **`src/`** (namespace `LucaCss\RackManager`, PSR-4) concentra a lógica pura e testável:
  - `RackLayout`: mapa de slots, U ocupados (ignorando descomissionados), percentual e faixa de alerta;
  - `Validator`: validação/normalização de ativos, racks e cabos alinhada ao `schema.sql`;
  - `Html`: escape HTML, serialização segura para atributos/JS e badges;
  - `DbConfig` / `Env`: configuração do banco a partir de variáveis de ambiente.
- **`bootstrap.php`** usa o autoload do Composer quando presente; sem `vendor/`, registra um autoloader PSR-4 mínimo, então a aplicação roda mesmo sem `composer install`.

### API

| Método | Endpoint | Descrição |
|--------|----------|-----------|
| GET  | `api.php?action=racks` | Lista racks com ocupação |
| GET  | `api.php?action=assets[&rack_id=N]` | Lista ativos (opcionalmente de um rack) |
| GET  | `api.php?action=cables[&rack_id=N]` | Lista cabos (opcionalmente de um rack) |
| GET  | `api.php?action=stats` | Estatísticas gerais e últimos ativos |
| POST | `api.php?action=add_asset` | Cria ativo |
| POST | `api.php?action=update_asset` | Atualiza ativo (`id` obrigatório) |
| POST | `api.php?action=delete_asset` | Remove ativo (`id`) |
| POST | `api.php?action=add_rack` | Cria rack |
| POST | `api.php?action=update_rack` | Atualiza rack (`id` obrigatório) |
| POST | `api.php?action=add_cable` | Registra cabo |
| POST | `api.php?action=delete_cable` | Remove cabo (`id`) |

Requisições `POST` exigem `Content-Type: application/json`. Exemplo:

```bash
curl -X POST "http://localhost:8000/api.php?action=add_asset" \
  -H "Content-Type: application/json" \
  -d '{"hostname":"SRV-NOVO-01","tipo":"servidor","rack_id":1,"posicao_u":10,"altura_u":2,"ip_gerencia":"10.10.1.50","status":"ativo"}'
```

## Requisitos

- PHP 8.1+ (CI em 8.2 e 8.3) com as extensões `pdo`, `pdo_mysql` e `mbstring`
- MySQL 5.7+ ou MariaDB 10.3+
- Composer (apenas para rodar os testes)

## Configuração

A conexão é configurada **somente por variáveis de ambiente**; nenhuma credencial fica no código. Defina-as no servidor web (por exemplo, `SetEnv` no Apache ou `fastcgi_param` no Nginx) ou, em desenvolvimento, copie `.env.example` para `.env` (o arquivo é ignorado pelo Git).

| Variável | Padrão | Descrição |
|----------|--------|-----------|
| `DB_HOST` | `localhost` | Host do MySQL |
| `DB_PORT` | `3306` | Porta do MySQL |
| `DB_NAME` | `rack_manager` | Nome do banco |
| `DB_USER` | `rack_manager` | Usuário da aplicação (não use `root`) |
| `DB_PASS` | *(vazio)* | Senha do usuário |
| `DB_CHARSET` | `utf8mb4` | Charset da conexão |
| `APP_CORS_ORIGIN` | *(vazio)* | Origem externa autorizada a chamar a API; vazio = apenas a mesma origem |

Usuário MySQL com privilégios mínimos:

```sql
CREATE USER 'rack_manager'@'localhost' IDENTIFIED BY 'troque-esta-senha';
GRANT SELECT, INSERT, UPDATE, DELETE ON rack_manager.* TO 'rack_manager'@'localhost';
```

## Como executar

```bash
# 1. Crie o banco, as tabelas e os dados de exemplo
mysql -u root -p < schema.sql

# 2. Configure as variáveis de ambiente
cp .env.example .env   # edite DB_USER / DB_PASS

# 3. Suba o servidor embutido do PHP
php -S localhost:8000
```

Acesse `http://localhost:8000`. Em Apache, basta publicar a pasta: o `.htaccess` incluído bloqueia o acesso a arquivos ocultos (como `.env`), `src/`, `tests/` e `vendor/`.

> O servidor embutido do PHP não aplica o `.htaccess`. Use-o apenas localmente e, se preferir, exporte as variáveis no shell em vez de criar o `.env`.

## Testes

```bash
composer install
vendor/bin/phpunit
```

A suíte (PHPUnit 10) cobre o mapa de slots e o cálculo de ocupação, as regras de validação da API, o escape de HTML/JS e a leitura de configuração, sem precisar de banco de dados. O workflow `ci` roda lint (`php -l`) e os testes em PHP 8.2 e 8.3 a cada push e pull request.

## Estrutura

```
rack-manager/
├── .github/workflows/ci.yml  # Lint + PHPUnit (PHP 8.2 e 8.3)
├── src/
│   ├── DbConfig.php          # Configuração do MySQL via ambiente
│   ├── Env.php               # Leitura de variáveis e do .env opcional
│   ├── Html.php              # Escape e badges
│   ├── RackLayout.php        # Mapa de slots e ocupação
│   └── Validator.php         # Validação/normalização da API
├── tests/                    # Testes PHPUnit
├── api.php                   # API JSON
├── assets.php                # CRUD de ativos
├── bootstrap.php             # Autoload + .env
├── cables.php                # Registro de cabos
├── db.php                    # Conexão PDO e helpers de consulta
├── index.php                 # Dashboard
├── rack-view.php             # Diagrama visual do rack
├── racks.php                 # Listagem de racks
├── schema.sql                # Estrutura do banco + dados de exemplo
├── style.css                 # Tema escuro
├── .env.example
├── .htaccess
├── composer.json
└── phpunit.xml.dist
```

## Segurança

- **SQL Injection**: todas as consultas usam PDO com prepared statements e `ATTR_EMULATE_PREPARES = false`; IDs são validados como inteiros positivos e campos enumerados (tipo, status, tipo de cabo) são conferidos contra listas fechadas.
- **XSS**: toda saída passa por `htmlspecialchars` (`ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8). Dados embutidos em atributos `onclick` são serializados como JSON com `JSON_HEX_*`, e o painel de detalhes do diagrama monta o DOM com `textContent` em vez de `innerHTML`.
- **Configuração**: credenciais apenas em variáveis de ambiente ou `.env` não versionado; o padrão deixou de ser `root` sem senha.
- **Vazamento de informação**: erros de banco são registrados com `error_log` e o usuário recebe apenas uma mensagem genérica.
- **API**: sem `Access-Control-Allow-Origin: *`; escritas exigem `Content-Type: application/json`, o que bloqueia CSRF por formulários e "simple requests" vindos de outras origens.
- **Limitação conhecida**: a aplicação **não possui autenticação**. Não a exponha em rede pública sem uma camada de acesso (por exemplo, autenticação no proxy reverso ou HTTP Basic no Apache).

## Licença

Distribuído sob a licença MIT. Veja [LICENSE](LICENSE).
