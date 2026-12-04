#!/usr/bin/env python3
"""Testa cadastro/login, isolamento entre contas e CRUDs via HTTP.
Cria duas contas e remove apenas clientes/pedidos criados nesta execução.
As contas permanecem vazias. Senhas e cookies não são registrados.
"""
import argparse
from datetime import datetime, timezone
from html import escape
from html.parser import HTMLParser
import http.cookiejar
import json
from pathlib import Path
import secrets
import urllib.error
import urllib.parse
import urllib.request
import uuid

class SemRedirecionamento(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None

class Pagina(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.campos, self.links = {}, []
        self.feed(html)
    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'input' and 'name' in a:
            self.campos[a['name']] = a.get('value', '')
        if tag == 'a' and 'href' in a:
            self.links.append(urllib.parse.parse_qs(urllib.parse.urlsplit(a['href']).query))

class Navegador:
    def __init__(self, base):
        self.base = base.rstrip('/') + '/'
        self.cookies = http.cookiejar.CookieJar()
        self.http = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies), SemRedirecionamento())
    def request(self, rota='', dados=None, metodo=None):
        corpo = urllib.parse.urlencode(dados).encode() if dados is not None else None
        req = urllib.request.Request(self.base + rota, data=corpo, method=metodo)
        try:
            res = self.http.open(req, timeout=60)
        except urllib.error.HTTPError as exc:
            res = exc
        with res:
            return res.status, res.read().decode('utf-8'), res.headers
    def token(self, rota):
        status, html, _ = self.request(rota)
        assert status == 200, f'Formulário {rota}: HTTP {status}'
        token = Pagina(html).campos.get('csrf')
        assert token, f'Formulário {rota} sem CSRF'
        return token
    def post(self, rota, dados, formulario):
        return self.request(rota, dict(dados, csrf=self.token(formulario)))

class Verificador:
    def __init__(self, base, banco):
        self.a, self.b = Navegador(base), Navegador(base)
        self.banco, self.resultados = banco, []
        self.tag = uuid.uuid4().hex[:12]
        self.senha = secrets.token_urlsafe(20)
    def check(self, nome, ok):
        self.resultados.append({'verificacao': nome, 'aprovado': bool(ok)})
        print(('OK: ' if ok else 'FALHOU: ') + nome, flush=True)
        if not ok: raise AssertionError(nome)
    def conta(self, nav, sufixo):
        email = f'qa-{self.tag}-{sufixo}@example.com'
        dados = dict(nome='Conta de verificação', email=email, senha=self.senha, confirmacao_senha=self.senha)
        self.check(f'Cadastro da conta {sufixo}', nav.post('?acao=registrar', dados, '?acao=cadastro')[0] == 303)
        self.check(f'Login da conta {sufixo}', nav.post('?acao=entrar', dict(email=email, senha=self.senha), '?acao=login')[0] == 303)
        return email
    def id_da_lista(self, nav, rota, acao):
        status, html, _ = nav.request(rota)
        ids = [p['id'][0] for p in Pagina(html).links if p.get('acao') == [acao] and 'id' in p]
        self.check(f'Registro disponível em {rota}', status == 200 and len(ids) == 1)
        return ids[0]
    def executar(self):
        a, b = self.a, self.b
        status, body, _ = a.request('?acao=saude')
        self.check('Saúde e banco esperados', status == 200 and json.loads(body) == {'status': 'ok', 'banco': self.banco})
        status, _, headers = a.request()
        self.check('Página inicial exige login', status == 303 and 'login' in headers.get('Location', ''))
        self.check('CEP sem sessão é recusado', a.request('?acao=cep&cep=01001000')[0] == 401)
        self.check('Cadastro sem token é recusado', a.request('?acao=registrar', {})[0] == 403)
        self.check('Validação de cadastro no servidor', a.post('?acao=registrar', dict(nome='Teste', email='invalido', senha='123', confirmacao_senha='456'), '?acao=cadastro')[0] == 422)
        email = self.conta(a, 'a')
        self.conta(b, 'b')
        cliente = dict(id='', nome='Cliente de verificação', email=f'cliente-{self.tag}@example.com', cep='01001-000', logradouro='Praça da Sé', numero='10', complemento='', bairro='Sé', cidade='São Paulo', uf='SP')
        self.check('Criar cliente', a.post('?acao=salvar', cliente, '?acao=novo')[0] == 303)
        cid = self.id_da_lista(a, '?acao=listar', 'editar')
        self.check('Conta B não lista cliente da A', cliente['email'] not in b.request('?acao=listar')[1])
        self.check('Conta B não abre cliente da A', b.request('?acao=editar&id=' + cid)[0] == 404)
        editado = dict(cliente, id=cid, nome='Cliente atualizado', cidade='Ribeirão Preto')
        self.check('Conta B não altera cliente da A', b.post('?acao=salvar', editado, '?acao=novo')[0] == 404)
        self.check('Conta B não exclui cliente da A', b.post('?acao=excluir_confirmado', {'id': cid}, '?acao=novo')[0] == 404)
        self.check('Duplicidade de e-mail na mesma conta', a.post('?acao=salvar', dict(cliente, email=cliente['email'].upper()), '?acao=novo')[0] == 422)
        self.check('Mesmo e-mail em conta diferente permitido', b.post('?acao=salvar', cliente, '?acao=novo')[0] == 303)
        bid = self.id_da_lista(b, '?acao=listar', 'editar')
        self.check('Editar cliente', a.post('?acao=salvar', editado, '?acao=editar&id=' + cid)[0] == 303)
        campos = Pagina(a.request('?acao=editar&id=' + cid)[1]).campos
        self.check('Edição de cliente persistida', campos.get('nome') == editado['nome'] and campos.get('cidade') == editado['cidade'])
        self.check('Buscar cliente', cliente['email'] in a.request('?acao=listar&busca=' + urllib.parse.quote('RIBEIRÃO'))[1])
        for campo, valor in [('email', 'invalido'), ('cep', '123'), ('uf', 'XX'), ('numero', '')]:
            self.check('Validação de cliente: ' + campo, a.post('?acao=salvar', dict(editado, **{campo: valor}), '?acao=editar&id=' + cid)[0] == 422)
        marcacao = '<script>alert(1)</script>'
        self.check('Gravar texto com marcação', a.post('?acao=salvar', dict(editado, nome=marcacao), '?acao=editar&id=' + cid)[0] == 303)
        html = a.request('?acao=listar')[1]
        self.check('Saída protege contra XSS', marcacao not in html and escape(marcacao) in html)
        self.check('Restaurar nome legível', a.post('?acao=salvar', editado, '?acao=editar&id=' + cid)[0] == 303)
        pedido = dict(id='', cliente_id=cid, descricao='Serviço de integração', valor='125.50', situacao='pendente')
        self.check('Criar pedido relacionado ao cliente', a.post('?acao=pedido_salvar', pedido, '?acao=pedido_novo')[0] == 303)
        pid = self.id_da_lista(a, '?acao=pedidos', 'pedido_editar')
        self.check('Conta B não lista pedido da A', 'Serviço de integração' not in b.request('?acao=pedidos')[1])
        self.check('Conta B não abre pedido da A', b.request('?acao=pedido_editar&id=' + pid)[0] == 404)
        self.check('Conta B não cria pedido para cliente da A', b.post('?acao=pedido_salvar', pedido, '?acao=pedido_novo')[0] in (404, 422))
        self.check('Conta B não altera pedido da A', b.post('?acao=pedido_salvar', dict(pedido, id=pid), '?acao=pedido_novo')[0] == 404)
        self.check('Conta B não exclui pedido da A', b.post('?acao=pedido_excluir_confirmado', {'id': pid}, '?acao=pedido_novo')[0] == 404)
        for campo, valor in [('valor', '-1'), ('valor', '10.123'), ('valor', '100000000'), ('descricao', ''), ('situacao', 'desconhecida')]:
            self.check('Validação de pedido: ' + campo + '=' + valor, a.post('?acao=pedido_salvar', dict(pedido, id=pid, **{campo: valor}), '?acao=pedido_editar&id=' + pid)[0] == 422)
        alterado = dict(pedido, id=pid, descricao='Serviço concluído', valor='180.00', situacao='concluido')
        self.check('Editar pedido', a.post('?acao=pedido_salvar', alterado, '?acao=pedido_editar&id=' + pid)[0] == 303)
        html = a.request('?acao=pedidos')[1]
        self.check('Edição de pedido persistida', 'Serviço concluído' in html and '180' in html)
        self.check('GET excluir cliente apenas confirma', a.request('?acao=excluir&id=' + cid)[0] == 200 and a.request('?acao=editar&id=' + cid)[0] == 200)
        self.check('Cliente com pedido não pode ser excluído', a.post('?acao=excluir_confirmado', {'id': cid}, '?acao=excluir&id=' + cid)[0] == 409)
        self.check('Exclusão via GET é recusada', a.request('?acao=excluir_confirmado&id=' + cid)[0] == 405)
        self.check('POST com CSRF inválido é recusado', a.request('?acao=pedido_excluir_confirmado', {'id': pid, 'csrf': 'invalido'})[0] == 403)
        self.check('Excluir pedido', a.post('?acao=pedido_excluir_confirmado', {'id': pid}, '?acao=pedido_excluir&id=' + pid)[0] == 303)
        self.check('Pedido excluído deixa de existir', a.request('?acao=pedido_editar&id=' + pid)[0] == 404)
        self.check('Excluir cliente sem pedidos', a.post('?acao=excluir_confirmado', {'id': cid}, '?acao=excluir&id=' + cid)[0] == 303)
        self.check('Cliente excluído deixa de existir', a.request('?acao=editar&id=' + cid)[0] == 404)
        self.check('Remover cliente criado pela conta B', b.post('?acao=excluir_confirmado', {'id': bid}, '?acao=excluir&id=' + bid)[0] == 303)
        self.check('ID malformado é recusado', a.request('?acao=editar&id[]=1')[0] == 404)
        self.check('Ação desconhecida retorna 404', a.request('?acao=nao_existe')[0] == 404)
        self.check('Salvar via GET retorna 405', a.request('?acao=salvar')[0] == 405)
        self.check('POST na listagem retorna 405', a.request('?acao=listar', {})[0] == 405)
        for caminho in ['config/banco.php', 'storage/clientes.sqlite', '.env', 'docs/schema.sql']:
            self.check('Arquivo privado não é servido: ' + caminho, a.request(caminho)[0] in (403, 404))
        self.check('CEP inválido retorna 422', a.request('?acao=cep&cep=123')[0] == 422)
        status, body, _ = a.request('?acao=cep&cep=01001000')
        endereco = json.loads(body).get('endereco', {})
        self.check('Consulta real ao ViaCEP', status == 200 and endereco.get('cidade') == 'São Paulo' and endereco.get('uf') == 'SP')
        self.check('CEP inexistente retorna 404', a.request('?acao=cep&cep=00000000')[0] == 404)
        self.check('Logout', a.post('?acao=sair', {}, '?acao=listar')[0] == 303)
        self.check('Sessão encerrada perde acesso', a.request('?acao=pedidos')[0] == 303)
        self.check('Senha incorreta não autentica', a.post('?acao=entrar', {'email': email, 'senha': 'senha-incorreta'}, '?acao=login')[0] == 401)
        self.check('Login após encerrar sessão', a.post('?acao=entrar', {'email': email, 'senha': self.senha}, '?acao=login')[0] == 303)
        self.check('Conta continua acessível após login', a.request('?acao=listar')[0] == 200)
        self.check('Logout final', a.post('?acao=sair', {}, '?acao=listar')[0] == 303)

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--base-url', default='http://127.0.0.1:8097/')
    p.add_argument('--banco', choices=['pgsql', 'sqlite'], default='pgsql')
    p.add_argument('--relatorio', type=Path)
    args = p.parse_args()
    teste = Verificador(args.base_url, args.banco)
    erro = None
    try: teste.executar()
    except Exception as exc:
        erro = str(exc) if isinstance(exc, AssertionError) else type(exc).__name__
        print('Falha: ' + erro)
    relatorio = dict(executado_em_utc=datetime.now(timezone.utc).isoformat(), base_url=args.base_url, banco=args.banco, aprovado=erro is None, verificacoes=teste.resultados, erro=erro)
    if args.relatorio:
        args.relatorio.parent.mkdir(parents=True, exist_ok=True)
        args.relatorio.write_text(json.dumps(relatorio, ensure_ascii=False, indent=2) + '\n')
    print(f"{sum(x['aprovado'] for x in teste.resultados)}/{len(teste.resultados)} verificações aprovadas.")
    return 0 if erro is None else 1

if __name__ == '__main__':
    raise SystemExit(main())
