# Cadastro de clientes - versão para nuvem

Continuação do projeto de Programação para Web II: aplicação em **PHP 8.3, MVC e PostgreSQL**, com consulta de endereço pelo ViaCEP. Permite cadastrar, listar, buscar e editar clientes; não possui exclusão nem login.

## Situação da publicação

A aplicação está publicada no **Render**, com **PostgreSQL 16 no Neon**.

**URL de acesso:** [https://cadastro-clientes-web-ii.onrender.com/](https://cadastro-clientes-web-ii.onrender.com/)

**Código desta entrega:** [branch trabalho-final-ii](https://github.com/VitorHugo7/cadastro-clientes/tree/trabalho-final-ii).

| Componente | Configuração |
|---|---|
| Aplicação | PHP 8.3 e Apache em Docker |
| Hospedagem | Render, plano Free |
| Banco remoto | Neon, plano Free, PostgreSQL 16 |
| Conexão | PDO PostgreSQL com TLS |

A atividade TRABALHO-FINAL II pede continuidade do projeto anterior, deploy, banco em nuvem, URL de acesso e documentação em PDF, com entrega em 03/12/2026.

## Verificações em produção

Em 28/11/2026, passaram **28 de 28 verificações HTTP** na URL pública, incluindo saúde com banco `pgsql`, cadastro e edição por POST, busca, validação dos campos, recusa de e-mail duplicado, tratamento de rotas e consulta real ao ViaCEP. Também foi conferido no navegador o preenchimento de Praça da Sé, bairro Sé, São Paulo/SP, usando o CEP `01001000`.

A persistência foi confirmada em uma verificação adicional: após reiniciar o serviço no Render, a rota de saúde voltou a informar `status: ok` e banco `pgsql`; a busca encontrou o mesmo registro fictício, com o mesmo identificador, e-mail e dados salvos antes do reinício. Os registros permanecem no PostgreSQL do Neon, independentemente do processo da aplicação.

## Executar com PostgreSQL local

Com o Docker disponível, execute na raiz do projeto:

```sh
docker compose -p cadastro-clientes-nuvem-teste up -d --build
```

Abra [http://127.0.0.1:8097](http://127.0.0.1:8097). O ambiente inclui Apache/PHP e PostgreSQL 16. O volume `dados_postgres` mantém os registros quando o contêiner da aplicação é reiniciado. As credenciais presentes no Compose servem somente para esse ambiente local.

Para encerrar sem apagar os registros:

```sh
docker compose -p cadastro-clientes-nuvem-teste down
```

## Executar com SQLite local

Requisitos: PHP 8.3 ou superior com `pdo_sqlite` e `curl`. No Mac, execute `bash iniciar.command` na raiz do projeto. O iniciador procura uma instalação compatível, incluindo o MAMP, e usa a porta **8087**.

Ou, com um PHP compatível no terminal:

```sh
php -S 127.0.0.1:8087 -t public public/index.php
```

Abra [http://127.0.0.1:8087](http://127.0.0.1:8087). Sem `DATABASE_URL`, o ambiente local cria `storage/clientes.sqlite`. A pasta precisa permitir escrita. Em produção, a ausência de `DATABASE_URL` provoca erro: o sistema não troca silenciosamente o banco em nuvem por SQLite.

## Publicar no Render e Neon

1. Criar um projeto PostgreSQL no Neon e obter a URL de conexão.
2. No Render, criar um serviço web Docker a partir do repositório e da branch com esta versão. O arquivo `render.yaml` também permite configurar um Blueprint.
3. Definir `APP_ENV=production` e cadastrar `DATABASE_URL` como variável secreta no painel do Render. A conexão PostgreSQL usa TLS (`sslmode=require` por padrão).
4. Executar o deploy. O Dockerfile instala `pdo_pgsql`, `pdo_sqlite` e `curl`; o Apache serve somente a pasta `public`.
5. Abrir a URL HTTPS fornecida pelo Render, consultar `?acao=saude` e demonstrar cadastro, busca e edição.
6. Reiniciar ou fazer um novo deploy da aplicação e conferir que os registros continuam no PostgreSQL.
7. Registrar a URL pública e os resultados reais na documentação em PDF antes de entregar.

O schema de `database/postgres.sql` é aplicado automaticamente na conexão inicial. Ele cria a tabela e o índice de e-mail sem apagar registros. Não envie senhas, arquivos `.env` ou bancos SQLite ao GitHub. O arquivo `.env.example` é somente um modelo: o projeto lê variáveis do ambiente e não carrega esse arquivo automaticamente.

O plano gratuito do Render pode suspender a aplicação após inatividade; o primeiro acesso pode demorar. Confira os limites vigentes nas páginas oficiais dos provedores antes da apresentação.

## Organização MVC

| Arquivo | Responsabilidade |
|---|---|
| `public/index.php` | Validar a ação e o método HTTP, encaminhar ao Controller e responder à verificação de saúde |
| `app/Controllers/ClienteController.php` | Coordenar a validação, gravação e apresentação |
| `app/Models/Cliente.php` | Validar os campos e executar consultas SQL parametrizadas |
| `app/Views/clientes.php` | Gerar a lista e o formulário em HTML/PHP |
| `app/Services/ViaCepService.php` | Consultar e tratar a resposta do ViaCEP |
| `config/banco.php` | Escolher a conexão com PostgreSQL ou SQLite local |
| `database/postgres.sql` | Criar a estrutura PostgreSQL |
| `public/assets/cep.js` | Preencher os campos de endereço sem recarregar a página |
| `Dockerfile`, `deploy/` e `render.yaml` | Preparar o servidor e a implantação |

O formulário envia POST ao roteamento; o Controller chama o Model para validar e gravar. No sucesso, uma resposta 303 redireciona para a listagem. No erro, a View reapresenta os campos com as mensagens. A sessão guarda apenas a mensagem de sucesso.

## Rotas

| Método | URL relativa | Função |
|---|---|---|
| GET | `?acao=listar&busca=texto` | Listar ou buscar por nome, e-mail e cidade |
| GET | `?acao=novo` | Abrir cadastro |
| GET | `?acao=editar&id=1` | Abrir edição |
| POST | `?acao=salvar` | Cadastrar ou editar, conforme o campo `id` |
| GET | `?acao=cep&cep=01001000` | Consultar endereço e responder JSON |
| GET | `?acao=saude` | Verificar aplicação e conexão com o banco |

A ausência de `acao` abre a listagem. Ações desconhecidas retornam 404; métodos não permitidos retornam 405. A consulta ao ViaCEP não grava o cliente: a gravação acontece somente ao salvar o formulário.

## Dados e limites

A tabela `clientes` contém identificação, nome, e-mail, CEP, logradouro, número, complemento, bairro, cidade, UF e datas de criação/atualização. O e-mail é único sem diferenciar maiúsculas e minúsculas. A aplicação valida campos obrigatórios, formato do e-mail, CEP e UF.

Esta é uma demonstração acadêmica **sem controle de acesso**. Qualquer visitante pode consultar e alterar os registros. Utilize apenas dados fictícios. A integração com ViaCEP é opcional para preencher o endereço: em caso de falha, os campos permanecem editáveis.

## Referências

- [Código da entrega: branch trabalho-final-ii](https://github.com/VitorHugo7/cadastro-clientes/tree/trabalho-final-ii)
- [Docker no Render](https://render.com/docs/docker)
- [Planos gratuitos do Render](https://render.com/docs/free)
- [Conexão com o Neon](https://neon.com/docs/connect/connect-from-any-app)
- [ViaCEP](https://viacep.com.br/)
