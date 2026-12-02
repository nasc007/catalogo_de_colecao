# Catálogo de Coleção

PWA responsivo para catalogar e consultar itens de uma coleção, com API REST em PHP/Slim e persistência em MySQL.

## Recursos

- Busca por nome, SKU, marca/série, observações e local, com filtros por categoria, condição e localização.
- Cadastro, edição e remoção de itens; contagem e valor total do resultado filtrado.
- Criação rápida de categorias e locais pela interface.
- Alternância entre visualização em grade e lista.
- PWA instalável, cache da interface e consulta dos últimos dados salvos quando estiver offline.

## Requisitos

- PHP 8.2 ou superior, com `pdo_mysql`.
- Composer 2.
- MySQL 8.0.16 ou superior.
- Apache com PHP e `mod_rewrite` para publicação no Apache. O servidor PHP integrado pode ser usado no desenvolvimento.

## Instalação local

Clone o repositório, instale as dependências e crie sua configuração local:

```powershell
git clone https://github.com/nasc007/catalogo_de_colecao.git
Set-Location catalogo_de_colecao
composer install
Copy-Item .env.example .env
```

Edite `.env` com os dados do seu MySQL. Não versione esse arquivo:

```dotenv
APP_ENV=development
APP_DEBUG=true
CORS_ALLOWED_ORIGINS=http://localhost,http://127.0.0.1

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=catalogo
DB_USERNAME=seu_usuario
DB_PASSWORD=sua_senha
```

Crie o banco e importe o esquema **uma única vez**, em uma base vazia:

```sql
CREATE DATABASE catalogo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;
```

No Windows, a partir da raiz do projeto, importe o arquivo usando o cliente MySQL:

```powershell
cmd /c "mysql -u SEU_USUARIO -p catalogo < sql\001_initial_schema.sql"
```

Se as tabelas já existem, pule a importação do esquema. O script não é uma migração idempotente.

Inicie o servidor local:

```powershell
composer serve
```

Acesse <http://127.0.0.1:8080>. A verificação da API está disponível em <http://127.0.0.1:8080/api/health>.

## Publicação no Apache

Configure o `DocumentRoot` para a pasta `public/`, não para a raiz do projeto. Exemplo para `httpd.conf` ou um VirtualHost:

```apache
DocumentRoot "C:/caminho/para/catalogo_de_colecao/public"

<Directory "C:/caminho/para/catalogo_de_colecao/public">
    AllowOverride All
    Require all granted
</Directory>
```

Habilite `mod_rewrite` e confirme que o Apache está configurado para executar PHP. O arquivo `public/.htaccess` define `index.html` como página inicial e encaminha as rotas da API para `index.php`.

Em produção, configure `.env` no servidor, defina `APP_DEBUG=false` e use HTTPS. Para instalar o PWA, o navegador exige HTTPS ou um contexto local como `localhost`.

## API

Todas as rotas da API usam JSON. Erros seguem o formato:

```json
{
  "error": {
    "code": "validation_error",
    "message": "Descrição do erro."
  }
}
```

| Método | Rota | Descrição |
|---|---|---|
| `GET` | `/api/health` | Verifica se a API está respondendo |
| `GET` | `/api/items` | Lista e filtra itens |
| `POST` | `/api/items` | Cria um item |
| `GET` | `/api/items/{id}` | Consulta um item |
| `PUT` | `/api/items/{id}` | Substitui os dados editáveis do item |
| `PATCH` | `/api/items/{id}` | Atualiza parcialmente um item |
| `DELETE` | `/api/items/{id}` | Remove um item |
| `GET` | `/api/categories` | Lista categorias |
| `POST` | `/api/categories` | Cria uma categoria |
| `GET` | `/api/locations` | Lista locais |
| `POST` | `/api/locations` | Cria um local |

Parâmetros de `GET /api/items`:

- `q`: busca textual.
- `category_id`, `condition_status`, `location_id`: filtros combináveis.
- `page` e `per_page`: paginação (`per_page` tem máximo de 100).

Exemplo:

```text
GET /api/items?q=câmera&condition_status=good&page=1&per_page=24
```

A listagem inclui `items`, metadados de `pagination` e o resumo `summary` com quantidade e valor total dos itens encontrados.

Exemplo de criação:

```http
POST /api/items
Content-Type: application/json
```

```json
{
  "title": "Câmera analógica",
  "category_id": 1,
  "location_id": null,
  "condition_status": "good",
  "purchase_price": 120.5,
  "purchase_date": "2025-11-02",
  "sku": "CAM-001",
  "subtitle_or_brand": "Canon",
  "notes": "Em bom estado"
}
```

Crie categorias e locais antes de referenciá-los em itens. Condições aceitas: `new`, `excellent`, `good`, `fair`, `poor` e `damaged`.

## Estrutura

```text
config/                 Configurações
docs/                   Pendências conhecidas
public/                 Raiz pública do PWA e ponto de entrada da API
  assets/               CSS, JavaScript e ícones
src/                    API Slim: Controllers, Services, Repositories e middleware
sql/                    Esquema inicial do MySQL
storage/uploads/        Diretório reservado para arquivos enviados
```

## Modo offline e limitações

O service worker mantém a interface disponível e o navegador guarda localmente os últimos dados recebidos. Sem conexão, a consulta é somente leitura; operações de escrita ficam desabilitadas e não são sincronizadas depois.

A seleção de foto oferece pré-visualização local, mas o servidor ainda não recebe nem processa imagens. Histórico de alterações também não está implementado. Consulte [docs/future-work.md](docs/future-work.md) para as pendências.

> **Segurança:** a API ainda não implementa autenticação ou autorização. Não a exponha à internet antes de adicionar esses controles e restringir `CORS_ALLOWED_ORIGINS` às origens necessárias.
