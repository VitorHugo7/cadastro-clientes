#!/usr/bin/env python3
"""Verifica a aplicação por HTTP, criando um único cliente fictício por execução.

Exemplo: python3 tests/verificar_http.py --base-url http://127.0.0.1:8097/ \
    --banco pgsql --relatorio resultado-http.json

Não inicia servidores, não abre o banco diretamente e não exclui registros.
"""

import argparse
from datetime import datetime, timezone
from html import escape
from html.parser import HTMLParser
import http.cookiejar
import json
from pathlib import Path
import sys
import urllib.error
import urllib.parse
import urllib.request
import uuid


class SemRedirecionamento(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Campos(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.valores = {}
        self.feed(html)

    def handle_starttag(self, tag, atributos):
        atributos = dict(atributos)
        if tag == 'input' and 'name' in atributos:
            self.valores[atributos['name']] = atributos.get('value', '')


class LinhasClientes(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.linhas = []
        self.linha = None
        self.feed(html)

    def handle_starttag(self, tag, atributos):
        if tag == 'tr':
            self.linha = {'textos': [], 'ids': []}
        if tag == 'a' and self.linha is not None:
            parametros = urllib.parse.parse_qs(urllib.parse.urlsplit(dict(atributos).get('href', '')).query)
            if parametros.get('acao') == ['editar']:
                self.linha['ids'].extend(parametros.get('id', []))

    def handle_data(self, texto):
        if self.linha is not None:
            self.linha['textos'].append(texto.strip())

    def handle_endtag(self, tag):
        if tag == 'tr' and self.linha is not None:
            self.linhas.append(self.linha)
            self.linha = None


class Verificador:
    def __init__(self, base_url, banco):
        self.base_url = base_url.rstrip('/') + '/'
        self.banco = banco
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),
            SemRedirecionamento(),
        )
        self.resultados = []
        self.email = 'teste-nuvem-' + uuid.uuid4().hex + '@example.com'
        self.cliente_id = None

    def requisitar(self, caminho='', dados=None, metodo=None):
        corpo = urllib.parse.urlencode(dados).encode() if dados is not None else None
        requisicao = urllib.request.Request(self.base_url + caminho, data=corpo, method=metodo)
        try:
            resposta = self.opener.open(requisicao, timeout=15)
        except urllib.error.HTTPError as erro:
            resposta = erro
        with resposta:
            # Headers são usados somente nas verificações; nunca são registrados.
            return resposta.status, resposta.read().decode('utf-8'), resposta.headers

    def conferir(self, nome, condicao, detalhe=''):
        self.resultados.append({'verificacao': nome, 'aprovado': bool(condicao), 'detalhe': detalhe})
        if not condicao:
            raise AssertionError(nome + (': ' + detalhe if detalhe else ''))

    def executar(self):
        status, corpo, _ = self.requisitar('?acao=saude')
        saude = json.loads(corpo) if status == 200 else {}
        self.conferir('Servidor e banco esperados disponíveis',
                      status == 200 and saude.get('status') == 'ok' and saude.get('banco') == self.banco,
                      f'HTTP {status}; banco esperado: {self.banco}')

        status, corpo, _ = self.requisitar('?acao=novo')
        campos = Campos(corpo).valores
        self.conferir('Formulário de novo cliente', status == 200 and 'nome' in campos and 'email' in campos)
        dados = dict(id='', nome='Cliente fictício de teste', email=self.email, cep='01001-000',
                     logradouro='Praça da Sé', numero='10', complemento='', bairro='Sé', cidade='São Paulo', uf='SP')
        status, _, headers = self.requisitar('?acao=salvar', dados)
        self.conferir('Cadastro por POST e redirecionamento',
                      status == 303 and headers.get('Location') == '?acao=listar', f'HTTP {status}')

        status, corpo, _ = self.requisitar('?acao=listar&' + urllib.parse.urlencode({'busca': self.email}))
        linhas = [linha for linha in LinhasClientes(corpo).linhas if self.email in linha['textos']]
        self.conferir('Cliente fictício persistido e encontrado na listagem',
                      status == 200 and len(linhas) == 1 and len(linhas[0]['ids']) == 1)
        identificador = linhas[0]['ids'][0]
        self.conferir('Identificador de edição válido', identificador.isdigit() and int(identificador) > 0)
        self.cliente_id = identificador

        status, corpo, _ = self.requisitar('?acao=editar&id=' + identificador)
        campos = Campos(corpo).valores
        self.conferir('Formulário de edição contém somente o registro de teste esperado',
                      status == 200 and campos.get('email') == self.email and campos.get('cep') == '01001000')
        editado = dict(dados, id=identificador, nome='Cliente fictício atualizado', cidade='Ribeirão Preto')
        self.conferir('Edição por POST', self.requisitar('?acao=salvar', editado)[0] == 303)
        status, corpo, _ = self.requisitar('?acao=editar&id=' + identificador)
        campos = Campos(corpo).valores
        self.conferir('Alteração persistida', status == 200 and campos.get('nome') == editado['nome']
                      and campos.get('cidade') == editado['cidade'])

        for descricao, busca in [('Busca sem diferenciar maiúsculas', self.email.upper()),
                                 ('Busca por cidade acentuada', 'ribeirão')]:
            status, corpo, _ = self.requisitar('?acao=listar&' + urllib.parse.urlencode({'busca': busca}))
            self.conferir(descricao, status == 200 and self.email in corpo)

        status, corpo, _ = self.requisitar('?acao=salvar', dict(dados, email=self.email.upper()))
        self.conferir('E-mail duplicado com caixa diferente é recusado',
                      status == 422 and 'já está cadastrado' in corpo)
        status, corpo, _ = self.requisitar('?acao=salvar', dict(editado, email='invalido'))
        self.conferir('E-mail inválido preserva dados e mostra mensagem',
                      status == 422 and Campos(corpo).valores.get('nome') == editado['nome'] and 'e-mail válido' in corpo)
        for campo, valor in [('cep', '123'), ('uf', 'XX'), ('numero', '')]:
            self.conferir('Validação de ' + campo,
                          self.requisitar('?acao=salvar', dict(editado, **{campo: valor}))[0] == 422)

        marcacao = '<b>Cliente fictício</b>'
        self.conferir('Salvar texto contendo marcação',
                      self.requisitar('?acao=salvar', dict(editado, nome=marcacao))[0] == 303)
        status, corpo, _ = self.requisitar('?acao=listar&' + urllib.parse.urlencode({'busca': self.email}))
        self.conferir('Marcação é escapada na listagem',
                      status == 200 and marcacao not in corpo and escape(marcacao) in corpo)
        status, corpo, _ = self.requisitar('?acao=editar&id=' + identificador)
        self.conferir('Marcação é escapada no formulário',
                      status == 200 and marcacao not in corpo and Campos(corpo).valores.get('nome') == marcacao)
        self.conferir('Cliente de teste finalizado com nome legível',
                      self.requisitar('?acao=salvar', editado)[0] == 303)

        self.conferir('ID inválido retorna 404', self.requisitar('?acao=editar&id=0')[0] == 404)
        self.conferir('Salvar por GET retorna 405', self.requisitar('?acao=salvar')[0] == 405)
        self.conferir('Listar por POST retorna 405', self.requisitar('?acao=listar', {})[0] == 405)
        for caminho in ['config/banco.php', 'storage/clientes.sqlite', '.env']:
            status, _, _ = self.requisitar(caminho)
            self.conferir('Arquivo privado inacessível: ' + caminho, status in (403, 404), f'HTTP {status}')
        status, corpo, _ = self.requisitar('?acao=cep&cep=123')
        self.conferir('Consulta com CEP inválido retorna 422', status == 422 and 'erro' in json.loads(corpo))

        # Falhas do provedor são registradas como falha: não há sucesso simulado.
        status, corpo, _ = self.requisitar('?acao=cep&cep=01001000')
        endereco = json.loads(corpo).get('endereco', {})
        self.conferir('Integração real com ViaCEP',
                      status == 200 and endereco.get('cidade') == 'São Paulo' and endereco.get('uf') == 'SP',
                      f'HTTP {status}; 502/504 podem indicar indisponibilidade do serviço externo')
        status, corpo, _ = self.requisitar('?acao=cep&cep=00000000')
        self.conferir('CEP inexistente retorna 404', status == 404 and 'erro' in json.loads(corpo), f'HTTP {status}')


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('--base-url', default='http://127.0.0.1:8097/')
    parser.add_argument('--banco', choices=['pgsql', 'sqlite'], default='pgsql')
    parser.add_argument('--relatorio', type=Path, help='Salvar evidência JSON, sem cookies ou credenciais.')
    argumentos = parser.parse_args()
    url = urllib.parse.urlsplit(argumentos.base_url)
    if url.scheme not in ('http', 'https') or not url.hostname or url.username or url.password or url.query or url.fragment:
        parser.error('--base-url deve ser uma URL HTTP/HTTPS sem credenciais, parâmetros ou fragmento.')
    teste = Verificador(argumentos.base_url, argumentos.banco)
    erro = None
    try:
        teste.executar()
    except AssertionError as falha:
        erro = str(falha)
    except (urllib.error.URLError, TimeoutError, OSError):
        erro = 'Não foi possível concluir a conexão HTTP dentro do limite de 15 segundos.'
    except (json.JSONDecodeError, UnicodeDecodeError):
        erro = 'A aplicação retornou conteúdo inválido para a resposta esperada.'

    relatorio = {
        'executado_em_utc': datetime.now(timezone.utc).isoformat(),
        'base_url': teste.base_url,
        'banco_esperado': argumentos.banco,
        'resultado': 'aprovado' if erro is None else 'reprovado',
        'verificacoes_executadas': len(teste.resultados),
        'verificacoes_aprovadas': sum(item['aprovado'] for item in teste.resultados),
        'cliente_ficticio': {'id': teste.cliente_id, 'email': teste.email},
        'erro': erro,
        'verificacoes': teste.resultados,
    }
    if argumentos.relatorio:
        argumentos.relatorio.parent.mkdir(parents=True, exist_ok=True)
        argumentos.relatorio.write_text(json.dumps(relatorio, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    for item in teste.resultados:
        print(('OK' if item['aprovado'] else 'FALHOU') + ': ' + item['verificacao'])
    print(f"{relatorio['verificacoes_aprovadas']}/{len(teste.resultados)} verificações aprovadas.")
    print('Registro fictício mantido para conferência: ' + teste.email)
    if erro:
        print('Falha: ' + erro, file=sys.stderr)
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
