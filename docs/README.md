# Cadastro de clientes e pedidos

**Aluno:** Vitor Hugo dos Santos Lima  
**RA:** 842982  
**Disciplina:** Programação para Web II - UNAERP

**Aplicação:** [https://cadastro-clientes-web-ii.onrender.com/](https://cadastro-clientes-web-ii.onrender.com/)  
**GitHub:** [Código-fonte, branch trabalho-final-ii](https://github.com/VitorHugo7/cadastro-clientes/tree/trabalho-final-ii)  
**Documentação em PDF:** [documentacao-trabalho-final-ii.pdf](../docs/documentacao-trabalho-final-ii.pdf)

## 1. Visão geral e escopo

O sistema organiza clientes e seus pedidos em uma aplicação web. Cada usuário cria sua conta e acessa somente os próprios registros. O cadastro de endereço pode ser preenchido pela consulta de CEP, e os pedidos ficam vinculados ao cliente correspondente.

O público-alvo são profissionais e pequenos negócios que precisam manter dados de contato, endereço e acompanhamento básico de pedidos em um só lugar.

O escopo inclui cadastro e login de usuários, CRUD de clientes, CRUD de pedidos e consulta ao ViaCEP. Os pedidos registram descrição, valor e situação. Estoque, emissão fiscal, pagamento e recuperação de senha por e-mail ficam fora do escopo.

### Primeiro acesso

Na página inicial, escolha Criar conta, preencha nome, e-mail, senha e confirmação da senha. Depois, entre com seu e-mail e senha. O cadastro é aberto, sem aprovação manual. Uma nova conta começa sem clientes e pedidos.

### Requisitos funcionais

| Código | Requisito |
| --- | --- |
| RF01 | Criar uma conta com nome, e-mail e senha. |
| RF02 | Entrar e sair do sistema por meio de uma sessão autenticada. |
| RF03 | Cadastrar, listar, buscar, editar e excluir clientes da própria conta. |
| RF04 | Consultar um CEP e preencher o endereço com os dados do ViaCEP. |
| RF05 | Cadastrar, listar, editar e excluir pedidos vinculados aos próprios clientes. |
| RF06 | Registrar descrição, valor e situação de cada pedido. |
| RF07 | Impedir a exclusão de um cliente enquanto ele possuir pedidos. |
| RF08 | Mostrar os erros de validação junto aos campos do formulário. |

### Requisitos não funcionais

| Código | Requisito |
| --- | --- |
| RNF01 | Executar PHP 8.3 com separação MVC e páginas renderizadas no servidor. |
| RNF02 | Disponibilizar a aplicação por HTTPS no Render e persistir os dados no PostgreSQL do Neon. |
| RNF03 | Usar snake_case nos nomes de tabelas, colunas e relacionamentos. |
| RNF04 | Guardar hashes de senha, proteger rotas e restringir dados ao usuário autenticado. |
| RNF05 | Validar no navegador e no servidor; usar SQL parametrizado e escapar saídas HTML. |
| RNF06 | Validar token CSRF em formulários POST; manter credenciais fora do repositório. |
| RNF07 | Permitir uso em computador e celular; manter os formulários utilizáveis sem JavaScript. |

## 2. Arquitetura do sistema

A aplicação é um monólito em PHP com arquitetura MVC. As páginas são renderizadas no servidor. ViaCepService é uma classe de integração dentro da aplicação.

![Arquitetura do sistema](../docs/diagramas/arquitetura.png)

O navegador envia uma requisição ao public/index.php. O roteamento valida a ação e o método HTTP, verifica a sessão quando necessário e chama o Controller. O Controller usa o Model para validar e acessar o banco e depois apresenta uma View. Ao salvar ou excluir, uma resposta 303 redireciona para a listagem, evitando repetir a operação ao recarregar a página.

O cadastro exige senha com pelo menos 8 caracteres e no máximo 72 bytes. As senhas são armazenadas com password_hash e verificadas com password_verify. O login regenera o identificador da sessão. As consultas usam parâmetros separados do SQL; textos são escapados ao gerar HTML. Todos os formulários POST enviam um token CSRF. No servidor, a propriedade de cada cliente e pedido é conferida antes de consultar, editar ou excluir.

### Estrutura de diretórios

| Caminho | Responsabilidade |
| --- | --- |
| public/index.php | Entrada HTTP, tabela de rotas, controle de sessão e encaminhamento aos Controllers. |
| app/Controllers/ | Recebe entradas, coordena os Models e escolhe a View ou o redirecionamento. |
| app/Models/ | Valida os campos e consulta/grava usuários, clientes e pedidos com PDO. |
| app/Views/ | Páginas de autenticação, clientes e pedidos em HTML/PHP. |
| app/Services/ViaCepService.php | Integração HTTP com ViaCEP e tratamento de falhas. |
| app/suporte.php | Funções compartilhadas de sessão, CSRF e escape de HTML. |
| config/banco.php | Conexão PostgreSQL em produção e SQLite no desenvolvimento local. |
| database/ | Scripts de criação e atualização da estrutura do banco. |
| public/assets/ | CSS e JavaScript da consulta de CEP. |
| deploy/, Dockerfile, render.yaml | Configuração do Apache/PHP, imagem Docker e serviço no Render. |
| docs/ | Documentação, schema.sql, diagramas e capturas da aplicação publicada. |
| tests/ | Verificações automatizadas dos fluxos HTTP. |

## 3. Modelagem do banco de dados

![Diagrama entidade-relacionamento](../docs/diagramas/der.png)

- Um usuário pode ter vários clientes. Um cliente pode ter vários pedidos.
- A aplicação exige um usuário autenticado para criar clientes e restringe as consultas por usuario_id. O acesso aos pedidos também verifica o usuário dono do cliente.
- O e-mail do usuário é único, sem diferenciar maiúsculas e minúsculas. O e-mail do cliente é único dentro da mesma conta.
- Clientes com pedidos não podem ser excluídos. É necessário excluir os pedidos primeiro. Cancelar um pedido altera sua situação e não apaga o registro.
- Registros antigos de clientes são preservados na migração, com usuario_id nulo. Eles não são exibidos nem atribuídos automaticamente a novas contas.

O relacionamento de clientes com usuários permite 0..1 usuário no banco por causa dos registros legados; todos os clientes criados pela aplicação têm um usuário. O esquema de produção usa PostgreSQL. PK identifica a chave primária; FK indica relacionamento com outra tabela; NOT NULL exige preenchimento; UNIQUE impede duplicidade. Restrições de comprimento e formato também são validadas pelo Model.

### usuarios

| Coluna | Tipo PostgreSQL | Restrições e finalidade |
| --- | --- | --- |
| id | INTEGER | PK; identidade gerada automaticamente. |
| nome | TEXT | NOT NULL; nome exibido na navegação. |
| email | TEXT | NOT NULL; índice UNIQUE em LOWER(email). |
| senha_hash | TEXT | NOT NULL; hash da senha, nunca a senha original. |
| criado_em | TIMESTAMPTZ | NOT NULL; DEFAULT CURRENT_TIMESTAMP. |

### clientes

| Coluna | Tipo PostgreSQL | Restrições e finalidade |
| --- | --- | --- |
| id | INTEGER | PK; identidade gerada automaticamente. |
| usuario_id | INTEGER | FK para usuarios.id, ON DELETE RESTRICT; NULL permitido para registros legados. |
| nome | TEXT | NOT NULL; 2 a 120 caracteres na aplicação. |
| email | TEXT | NOT NULL; UNIQUE em (usuario_id, LOWER(email)); formato validado. |
| cep | TEXT | NOT NULL; 8 dígitos normalizados. |
| logradouro | TEXT | NOT NULL; até 180 caracteres. |
| numero | TEXT | NOT NULL; até 20 caracteres. |
| complemento | TEXT | NOT NULL; DEFAULT ''; até 120 caracteres. |
| bairro | TEXT | NOT NULL; DEFAULT ''; até 100 caracteres. |
| cidade | TEXT | NOT NULL; até 100 caracteres. |
| uf | TEXT | NOT NULL; sigla de uma UF brasileira. |
| criado_em | TIMESTAMPTZ | NOT NULL; DEFAULT CURRENT_TIMESTAMP. |
| atualizado_em | TIMESTAMPTZ | NOT NULL; DEFAULT CURRENT_TIMESTAMP; atualizada na edição. |

### pedidos

| Coluna | Tipo PostgreSQL | Restrições e finalidade |
| --- | --- | --- |
| id | INTEGER | PK; identidade gerada automaticamente. |
| cliente_id | INTEGER | NOT NULL; FK para clientes.id; exclusão do cliente restrita. |
| descricao | TEXT | NOT NULL; até 200 caracteres na aplicação. |
| valor | NUMERIC(10,2) | NOT NULL; CHECK entre 0 e 99999999.99. |
| situacao | TEXT | NOT NULL; DEFAULT 'pendente'; CHECK: pendente, concluido ou cancelado. |
| criado_em | TIMESTAMPTZ | NOT NULL; DEFAULT CURRENT_TIMESTAMP. |
| atualizado_em | TIMESTAMPTZ | NOT NULL; DEFAULT CURRENT_TIMESTAMP; atualizada na edição. |

O SQL está em [../docs/schema.sql](../docs/schema.sql) e em `database/postgres.sql`. Em produção, a estrutura deve ser importada manualmente antes do deploy, usando docs/schema.sql. A aplicação verifica se o esquema está disponível e não executa migrações no banco de produção. A criação ou migração automática fica restrita aos ambientes local e test, preservando os registros existentes.

## 4. Rotas e endpoints

Todas as rotas usam o caminho `/` com o parâmetro de consulta `acao`: por exemplo, `/?acao=login`. A ausência de `acao` abre a listagem e redireciona visitantes sem sessão para o login. Como a interface usa formulários HTML, alterações são enviadas por POST; GET apenas consulta ou abre telas de confirmação.

| Método | acao | Autenticação | Parâmetros | Resposta |
| --- | --- | --- | --- | --- |
| GET | login | Não | - | 200; formulário de login. |
| GET | cadastro | Não | - | 200; formulário de criação de conta. |
| POST | registrar | Não | nome, email, senha, confirmacao_senha, csrf | 303 no sucesso; 422 nos erros. |
| POST | entrar | Não | email, senha, csrf | 303 no sucesso; 401 se inválido. |
| POST | sair | Sim | csrf | 303; encerra a sessão. |
| GET | listar | Sim | busca (opcional) | 200; lista de clientes. |
| GET | novo | Sim | - | 200; formulário de cliente. |
| GET | editar | Sim | id | 200; formulário preenchido; 404 se ausente. |
| POST | salvar | Sim | campos do cliente; id opcional; csrf | 303 sucesso; 422 validação; 404 id inexistente. |
| GET | excluir | Sim | id | 200; confirmação; 404 se ausente. |
| POST | excluir_confirmado | Sim | id, csrf | 303; 409 se houver pedidos; 404 se ausente. |
| GET | pedidos | Sim | - | 200; lista de pedidos. |
| GET | pedido_novo | Sim | - | 200; formulário de pedido. |
| GET | pedido_editar | Sim | id | 200; formulário preenchido; 404 se ausente. |
| POST | pedido_salvar | Sim | cliente_id, descricao, valor, situacao; id opcional; csrf | 303 sucesso; 422 validação; 404 id inexistente. |
| GET | pedido_excluir | Sim | id | 200; confirmação; 404 se ausente. |
| POST | pedido_excluir_confirmado | Sim | id, csrf | 303; exclui o pedido; 404 se ausente. |
| GET | cep | Sim | cep | 200 JSON; 422 formato; 404 ausente; 502/504 falha externa. |
| GET | saude | Não | - | 200 JSON: status e banco; 500 se indisponível. |

Os campos de cliente são `nome`, `email`, `cep`, `logradouro`, `numero`, `complemento`, `bairro`, `cidade` e `uf`. Os parâmetros de GET ficam na URL; os de POST são campos de formulário (`application/x-www-form-urlencoded`). O campo `id` em branco cria um registro e, preenchido, identifica uma edição.

Regras comuns: rota inexistente retorna 404; método incompatível, 405 com cabeçalho Allow; POST sem token CSRF válido, 403; corpo acima de 16 KiB, 413. Páginas protegidas redirecionam visitantes para login (303); a consulta de CEP sem sessão retorna JSON com 401. Registros de outra conta são tratados como não encontrados (404).

## 5. Implantação

### Variáveis de ambiente

| Variável | Uso |
| --- | --- |
| APP_ENV | production na hospedagem; local ou test no desenvolvimento. |
| DATABASE_URL | URL PostgreSQL do Neon, cadastrada como segredo no Render. |
| APP_DB_PATH | Caminho opcional do arquivo SQLite, somente para execução local. |

Em produção, DATABASE_URL é obrigatória. O sistema não recorre ao SQLite caso a conexão da nuvem esteja ausente. A conexão remota usa TLS; sslmode=disable é aceito somente em local ou test.

### Publicação no Render e Neon

1. **Obter o código.** Clonar o repositório e selecionar a branch trabalho-final-ii. O Dockerfile fica na raiz do projeto.

2. **Criar o banco no Neon.** Criar um projeto PostgreSQL e copiar a URL de conexão fornecida pelo painel. Usar TLS com sslmode=require. A senha fica no ambiente da hospedagem, fora do GitHub.

3. **Importar o SQL.** Antes do deploy, no SQL Editor do Neon, abrir o banco escolhido, colar todo o conteúdo de docs/schema.sql e executar. Este passo é obrigatório em produção. O arquivo é uma cópia de database/postgres.sql. Também é possível usar psql com DATABASE_URL configurada no ambiente.

4. **Criar o serviço no Render.** Criar um Web Service a partir do repositório VitorHugo7/cadastro-clientes. Selecionar a branch trabalho-final-ii, runtime Docker, diretório raiz vazio e Dockerfile ./Dockerfile. Pode-se usar o arquivo render.yaml como Blueprint.

5. **Configurar o ambiente.** Adicionar APP_ENV=production e DATABASE_URL com a conexão do Neon. Usar .env.example apenas como referência de nomes e formato; o PHP lê getenv e não carrega esse arquivo automaticamente.

6. **Executar o deploy.** Publicar o serviço e aguardar o estado Live. O Apache serve public/ e o contêiner contém PHP 8.3, pdo_pgsql, pdo_sqlite e curl. Configurar a rota de saúde /?acao=saude.

7. **Conferir a aplicação.** Abrir a URL HTTPS, criar uma conta, entrar, cadastrar um cliente e um pedido, editar e excluir. Conferir ?acao=saude. Após reiniciar o serviço, confirmar que os dados continuam disponíveis.

```sh
git clone --branch trabalho-final-ii https://github.com/VitorHugo7/cadastro-clientes.git
cd cadastro-clientes
# Com DATABASE_URL já configurada no ambiente:
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -1 -f docs/schema.sql
```

O endereço público desta instalação é https://cadastro-clientes-web-ii.onrender.com/. O banco permanece no Neon quando o contêiner da aplicação reinicia. No plano Free do Render, o serviço pode entrar em repouso após inatividade e o primeiro acesso pode demorar.

### Executar localmente com PostgreSQL

Com Docker disponível, na raiz do projeto:

```sh
docker compose -p cadastro-clientes-nuvem-teste up -d --build
```

Abrir http://127.0.0.1:8097. O Compose cria PostgreSQL 16 com volume persistente. As credenciais do Compose pertencem apenas ao ambiente local. Para parar sem apagar os dados:

```sh
docker compose -p cadastro-clientes-nuvem-teste down
```

### Alternativa local com SQLite

PHP 8.3 ou superior, com pdo_sqlite e curl. No Mac, executar `bash iniciar.command` ou usar:

```sh
php -S 127.0.0.1:8087 -t public public/index.php
```

Abrir http://127.0.0.1:8087. Sem DATABASE_URL no ambiente local, o projeto cria o banco em storage/clientes.sqlite. APP_DB_PATH permite selecionar outro arquivo.

## 6. Evidências de funcionamento

As capturas abaixo mostram a área útil dos fluxos executados na aplicação publicada em https://cadastro-clientes-web-ii.onrender.com/.

### Login

Tela de entrada com e-mail e senha e acesso ao cadastro de conta.

![Login](../docs/evidencias/01-login.png)

### Cadastro de conta

Formulário público para criar a conta com nome, e-mail, senha e confirmação.

![Cadastro de conta](../docs/evidencias/02-criar-conta.png)

### Cadastro de cliente e consulta de CEP

Formulário de Carlos Almeida. A consulta do CEP 01001000 preencheu Praça da Sé, bairro Sé, São Paulo/SP.

![Cadastro de cliente e consulta de CEP](../docs/evidencias/04-cadastro-cliente.png)

### Edição de cliente

Formulário preenchido para editar Carlos Almeida, com o complemento Sala 5. A gravação foi confirmada após salvar.

![Edição de cliente](../docs/evidencias/06-editar-cliente.png)

### Listagem de clientes

A listagem mostra Carlos Almeida e Mariana Souza, com a confirmação do cadastro e ações para editar e excluir.

![Listagem de clientes](../docs/evidencias/05-cliente-cadastrado.png)

### Edição de pedido

Pedido de Mariana Souza, com descrição, valor de R$ 350,00 e situação Concluído selecionada para salvar.

![Edição de pedido](../docs/evidencias/08-editar-pedido.png)

### Exclusão de pedido

Após excluir o pedido utilizado na verificação, a listagem mostra 0 pedidos.

![Exclusão de pedido](../docs/evidencias/11-pedido-excluido.png)

### Exclusão de cliente

Carlos Almeida foi excluído. A listagem mantém Mariana Souza e mostra 1 cliente.

![Exclusão de cliente](../docs/evidencias/12-cliente-excluido.png)

### Verificações

Foram aprovadas 68 verificações HTTP em cada ambiente: SQLite local, PostgreSQL local e aplicação publicada com PostgreSQL no Neon. Os testes cobrem cadastro e login, sessão, isolamento entre contas, CRUDs de clientes e pedidos, validações, token CSRF, rotas e consulta real ao ViaCEP. Após um novo deploy, a conta e o registro de Mariana Souza permaneceram no banco; um novo login permitiu consultá-los, confirmando a persistência no PostgreSQL remoto.

## Referências

- [PHP: password_hash](https://www.php.net/manual/pt_BR/function.password-hash.php)
- [PHP: PDO e prepared statements](https://www.php.net/manual/pt_BR/pdo.prepared-statements.php)
- [Render: deploy com Docker](https://render.com/docs/docker)
- [Render: plano gratuito](https://render.com/docs/free)
- [Neon: conexão PostgreSQL](https://neon.com/docs/connect/connect-from-any-app)
- [ViaCEP](https://viacep.com.br/)
