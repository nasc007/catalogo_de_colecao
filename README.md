# Catálogo de Coleção

PWA responsivo para catalogar e consultar itens de uma coleção, com API REST em PHP/Slim e persistência em MySQL.

## Recursos

- Busca por nome, SKU, marca/série, observações e local, com filtros por categoria, condição e localização.
- Cadastro, edição e remoção de itens; contagem e valor total do resultado filtrado.
- Criação rápida de categorias e locais pela interface.
- Alternância entre visualização em grade e lista.
- PWA instalável, cache da interface e consulta dos últimos dados salvos quando estiver offline.
- Galeria de até cinco fotos por item, com miniaturas, navegação e visualização ampliada; imagens privadas otimizadas para WebP.
- Cadastro e login por e-mail/senha; login Google opcional.
- Coleções, categorias e locais isolados por usuário, com sessão segura e proteção CSRF.

## Requisitos

- PHP 8.2 ou superior, com `pdo_mysql`.
- Extensões PHP `fileinfo` e `gd` com suporte a WebP.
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
APP_KEY=
SESSION_COOKIE_SECURE=false
GOOGLE_CLIENT_ID=

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=catalogo
DB_USERNAME=seu_usuario
DB_PASSWORD=sua_senha
```

Gere uma chave para proteção dos limites de tentativas e informe o valor em `APP_KEY`:

```powershell
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Em produção, use HTTPS, `APP_DEBUG=false` e `SESSION_COOKIE_SECURE=true`. Restrinja `CORS_ALLOWED_ORIGINS` às origens confiáveis.

Ative `extension=fileinfo` e `extension=gd` no `php.ini` usado pelo servidor e reinicie o PHP/Apache. O GD precisa oferecer suporte a WebP. Configure `upload_max_filesize=8M`, `max_file_uploads=5` e `post_max_size=42M` ou valores maiores para permitir o envio simultâneo de cinco fotos.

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

Para um banco novo, importe `sql\001_initial_schema.sql`. O script não é idempotente.

Se você criou as tabelas com a versão anterior do projeto, confirme primeiro que `items`, `categories` e `locations` continuam vazias e importe **uma única vez** `sql\002_multi_user_auth.sql`:

```powershell
cmd /c "mysql -u SEU_USUARIO -p catalogo < sql\002_multi_user_auth.sql"
```

A migração adiciona `users`, limites de tentativas e vínculos de propriedade. Ela pressupõe as tabelas originais vazias; se já houver registros, não a execute antes de definir e aplicar um plano explícito de atribuição de proprietário.

Se o banco já usa a migração multiusuário e a tabela `items` ainda tem a coluna `image_path`, faça um backup e aplique **uma única vez** `sql\003_item_galleries.sql`. Ela transfere o caminho da foto atual para `item_images` antes de remover a coluna antiga; os arquivos armazenados não são movidos nem excluídos. Não execute essa migração em um banco criado com o esquema atualizado de `sql\001_initial_schema.sql`.

```powershell
cmd /c "mysql -u SEU_USUARIO -p catalogo < sql\003_item_galleries.sql"
```

Para habilitar login Google, crie um OAuth Client ID do tipo Web no Google Cloud Console, inclua a origem HTTPS do PWA em “Authorized JavaScript origins” e defina `GOOGLE_CLIENT_ID` no `.env`. Sem esse valor, o login com e-mail/senha continua disponível. Não é necessário armazenar um Client Secret no servidor para esse fluxo.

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

Mantenha o cookie recebido em `GET /api/auth/csrf` e envie o valor de `data.csrf_token` no cabeçalho `X-CSRF-Token` em todas as requisições de escrita. Cadastro e login retornam um token novo após renovar a sessão. Senhas por e-mail devem ter entre 12 e 72 bytes.

| Método | Rota | Descrição |
|---|---|---|
| `GET` | `/api/health` | Verifica se a API está respondendo |
| `GET` | `/api/auth/csrf` | Cria/retorna token CSRF da sessão |
| `GET` | `/api/auth/config` | Informa se o login Google está configurado |
| `GET` | `/api/auth/me` | Retorna o usuário autenticado |
| `POST` | `/api/auth/register` | Cria conta e inicia sessão |
| `POST` | `/api/auth/login` | Inicia sessão por e-mail/senha |
| `POST` | `/api/auth/google` | Valida ID token Google no servidor |
| `POST` | `/api/auth/logout` | Encerra a sessão |
| `GET` | `/api/items` | Lista e filtra itens |
| `POST` | `/api/items` | Cria um item |
| `GET` | `/api/items/{id}` | Consulta um item |
| `PUT` | `/api/items/{id}` | Substitui os dados editáveis do item |
| `PATCH` | `/api/items/{id}` | Atualiza parcialmente um item |
| `DELETE` | `/api/items/{id}` | Remove um item |
| `GET` | `/api/items/{id}/images/{imageId}?variant=thumbnail` | Exibe a miniatura ou a imagem otimizada (`variant=full`) |
| `POST` | `/api/items/{id}/images` | Envia fotos (`multipart/form-data`, campos `images[]`; até cinco por item) |
| `DELETE` | `/api/items/{id}/images/{imageId}` | Remove uma foto do item |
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

## Contas e privacidade

As rotas de itens, categorias e locais exigem sessão autenticada. A sessão fica em cookie `HttpOnly`, com `SameSite=Lax`; em produção também deve usar `Secure`. Escritas exigem o cabeçalho `X-CSRF-Token`, e tentativas de autenticação são limitadas por IP e identificador.

O `user_id` é aplicado em todas as consultas e gravações. Chaves estrangeiras compostas também impedem que um item de uma conta aponte para categoria ou local de outra. Usuários não podem descobrir ou alterar itens de terceiros; IDs pertencentes a outra conta retornam como não encontrados.

O PWA particiona o cache offline por conta e o remove ao sair. A cópia offline é somente leitura e permanece armazenada no dispositivo até o logout; não use dispositivos compartilhados sem encerrar a sessão. A API e o app devem ser servidos pela mesma origem para que o cookie de sessão seja enviado corretamente.

O cadastro por e-mail não confirma a propriedade do endereço e ainda não há recuperação de senha. Contas Google e senha não são vinculadas automaticamente quando compartilham um e-mail; isso evita tomar uma conta que foi criada sem verificação. Planeje verificação de e-mail e recuperação antes de abrir o cadastro ao público geral.

## Estrutura

```text
config/                 Configurações
docs/                   Pendências conhecidas
public/                 Raiz pública do PWA e ponto de entrada da API
  assets/               CSS, JavaScript e ícones
src/                    API Slim: Controllers, Services, Repositories e middleware
sql/                    Esquema inicial do MySQL
storage/uploads/        Fotos WebP privadas, fora da raiz pública
```

## Modo offline e limitações

O service worker mantém a interface disponível e o navegador guarda localmente os últimos dados recebidos por conta. Um usuário que já entrou nesse navegador pode consultar seus últimos dados salvos quando estiver offline; operações de escrita ficam desabilitadas e não são sincronizadas depois.

A seleção permite até cinco fotos por item, em envios de uma ou mais fotos. Cada arquivo deve ser JPEG, PNG ou WebP de até 8 MB. O servidor valida o conteúdo, limita a imagem a 12 megapixels e gera versões WebP de até 1920 px e thumbnails de até 480 px. Os arquivos ficam em `storage/uploads/`, fora da raiz pública; o banco guarda somente os caminhos privados. A API só entrega imagens a quem possui o item. Histórico de alterações e limites por plano ainda não estão implementados. Consulte [docs/future-work.md](docs/future-work.md) para as pendências.
