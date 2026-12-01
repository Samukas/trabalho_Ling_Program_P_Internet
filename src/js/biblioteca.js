(function () {
    'use strict';

    var nucleo = window.TPI2;
    if (!nucleo) {
        return;
    }

    var POR_PAGINA = 15;
    var CHAVE_CARRINHO = 'tpi2_carrinho';

    var CATEGORIAS = {
        'ficcao': 'Ficção',
        'nao-ficcao': 'Não-ficção',
        'tecnico': 'Técnico / Acadêmico',
        'infantil': 'Infantil',
        'biografia': 'Biografia',
        'poesia': 'Poesia',
        'hq': 'HQ e Graphic Novel',
        'autoajuda': 'Autoajuda'
    };

    var livros = [];
    var pagina = 1;

    function elemento(id) {
        return document.getElementById(id);
    }

    function urlPhp(nome) {
        return (nucleo.base ? nucleo.base + '/' : '') + 'php/' + nome;
    }

    function nomeCategoria(codigo) {
        return CATEGORIAS[codigo] || codigo || 'Categoria não informada';
    }

    function criarCapa(livro, mini) {
        var capa = document.createElement('div');
        capa.className = 'tpi2-capa' + (mini ? ' tpi2-capa-mini' : '');
        if (livro.capa) {
            var img = document.createElement('img');
            img.src = urlPhp('capa.php?id=' + livro.id);
            img.alt = 'Capa do livro ' + livro.titulo;
            img.loading = 'lazy';
            capa.appendChild(img);
        } else {
            var sigla = document.createElement('span');
            sigla.setAttribute('aria-hidden', 'true');
            sigla.textContent = (livro.titulo || '?').trim().charAt(0).toUpperCase();
            capa.appendChild(sigla);
        }
        return capa;
    }

    function criarCard(livro) {
        var cartao = document.createElement('article');
        cartao.className = 'tpi2-card-livro';

        cartao.appendChild(criarCapa(livro, true));

        var titulo = document.createElement('h3');
        titulo.textContent = livro.titulo;
        cartao.appendChild(titulo);

        var categoria = document.createElement('span');
        categoria.className = 'tpi2-card-categoria';
        categoria.textContent = nomeCategoria(livro.categoria);
        cartao.appendChild(categoria);

        var botao = document.createElement('button');
        botao.type = 'button';
        botao.className = 'tpi2-btn-secundario';
        botao.textContent = 'Visualizar';
        botao.addEventListener('click', function () {
            abrirDetalhe(livro);
        });
        cartao.appendChild(botao);

        return cartao;
    }

    // Detalhe do livro: capa grande à direita com o nome por cima e as
    // informações (autor, categoria, ano e estoque) ao lado.
    function abrirDetalhe(livro) {
        var estoqueTexto = livro.estoque > 0
            ? livro.estoque + (livro.estoque === 1 ? ' exemplar em estoque' : ' exemplares em estoque')
            : 'Sem estoque no momento';

        var corpo = document.createElement('div');
        corpo.className = 'tpi2-detalhe';

        var info = document.createElement('dl');
        info.className = 'tpi2-detalhe-info';
        [
            ['Autor', livro.autor || 'Não informado'],
            ['Categoria', nomeCategoria(livro.categoria)],
            ['Ano de publicação', livro.ano_publicacao],
            ['Estoque', estoqueTexto]
        ].forEach(function (par) {
            var dt = document.createElement('dt');
            dt.textContent = par[0];
            var dd = document.createElement('dd');
            dd.textContent = par[1] == null ? '' : String(par[1]);
            info.appendChild(dt);
            info.appendChild(dd);
        });
        corpo.appendChild(info);

        var ladoCapa = document.createElement('div');
        ladoCapa.className = 'tpi2-detalhe-capa';
        var nome = document.createElement('p');
        nome.className = 'tpi2-detalhe-nome';
        nome.textContent = livro.titulo;
        ladoCapa.appendChild(nome);
        ladoCapa.appendChild(criarCapa(livro, false));
        corpo.appendChild(ladoCapa);

        nucleo.modal({
            titulo: 'Detalhes do livro',
            corpo: corpo,
            acoes: [
                {
                    texto: livro.estoque > 0 ? 'Pedir empréstimo' : 'Sem estoque',
                    classe: livro.estoque > 0 ? '' : 'tpi2-btn-secundario',
                    aoClicar: function () {
                        interagir(livro);
                    }
                },
                { texto: 'Fechar', classe: 'tpi2-btn-neutro' }
            ]
        });
    }

    function interagir(livro) {
        nucleo.sessaoServidor().then(function (sessao) {
            if (!sessao || !sessao.logado) {
                nucleo.popupLogin();
                return;
            }
            if (!(livro.estoque > 0)) {
                nucleo.toast('Esse livro está sem estoque no momento.', 'erro');
                return;
            }
            adicionarAoCarrinho(livro);
            nucleo.toast('"' + livro.titulo + '" foi para o carrinho de empréstimo.');
            setTimeout(function () {
                location.href = (nucleo.base ? nucleo.base + '/' : '') + 'emprestimos.html';
            }, 700);
        });
    }

    function adicionarAoCarrinho(livro) {
        var carrinho = [];
        try {
            var bruto = sessionStorage.getItem(CHAVE_CARRINHO);
            var lista = bruto ? JSON.parse(bruto) : [];
            if (Array.isArray(lista)) {
                carrinho = lista;
            }
        } catch (e) {
            carrinho = [];
        }
        for (var i = 0; i < carrinho.length; i++) {
            if (carrinho[i].livro_id === livro.id) {
                return;
            }
        }
        var limite = new Date();
        limite.setDate(limite.getDate() + 7);
        var devolucao = limite.getFullYear() + '-' +
            String(limite.getMonth() + 1).padStart(2, '0') + '-' +
            String(limite.getDate()).padStart(2, '0');
        carrinho.push({
            livro_id: livro.id,
            titulo: livro.titulo,
            autor: livro.autor,
            data_devolucao: devolucao
        });
        try {
            sessionStorage.setItem(CHAVE_CARRINHO, JSON.stringify(carrinho));
        } catch (e) {
            // sem sessionStorage: o carrinho vive so na memoria da pagina
        }
    }

    function render() {
        var grade = elemento('grade-livros');
        var info = elemento('resultado-info');
        var vazio = elemento('resultado-vazio');
        var paginacao = elemento('paginacao');
        grade.textContent = '';
        paginacao.textContent = '';

        var total = livros.length;
        info.textContent = total === 1 ? '1 livro encontrado.' : total + ' livros encontrados.';
        vazio.hidden = total > 0;

        var totalPaginas = Math.max(1, Math.ceil(total / POR_PAGINA));
        if (pagina > totalPaginas) {
            pagina = totalPaginas;
        }
        var inicio = (pagina - 1) * POR_PAGINA;
        var fim = Math.min(inicio + POR_PAGINA, total);

        for (var i = inicio; i < fim; i++) {
            grade.appendChild(criarCard(livros[i]));
        }

        // A numeração só aparece com mais de 15 livros; cresce junto com o acervo.
        if (totalPaginas > 1) {
            montarPaginacao(paginacao, totalPaginas);
        }
    }

    function montarPaginacao(paginacao, totalPaginas) {
        var rotulo = document.createElement('span');
        rotulo.className = 'tpi2-paginacao-rotulo';
        rotulo.textContent = 'Página ' + pagina + ' de ' + totalPaginas;
        paginacao.appendChild(rotulo);

        var anterior = document.createElement('button');
        anterior.type = 'button';
        anterior.className = 'tpi2-btn-secundario';
        anterior.textContent = 'Anterior';
        anterior.disabled = pagina === 1;
        anterior.addEventListener('click', function () {
            pagina--;
            render();
        });
        paginacao.appendChild(anterior);

        for (var n = 1; n <= totalPaginas; n++) {
            (function (numero) {
                var botao = document.createElement('button');
                botao.type = 'button';
                botao.className = 'tpi2-paginacao-numero' + (numero === pagina ? ' ativo' : '');
                botao.textContent = String(numero);
                botao.setAttribute('aria-label', 'Ir para a página ' + numero);
                botao.addEventListener('click', function () {
                    pagina = numero;
                    render();
                });
                paginacao.appendChild(botao);
            }(n));
        }

        var proxima = document.createElement('button');
        proxima.type = 'button';
        proxima.className = 'tpi2-btn-secundario';
        proxima.textContent = 'Próxima';
        proxima.disabled = pagina === totalPaginas;
        proxima.addEventListener('click', function () {
            pagina++;
            render();
        });
        paginacao.appendChild(proxima);
    }

    function carregar(termo) {
        var url = urlPhp('biblioteca.php') + '?q=' + encodeURIComponent(termo || '');

        fetch(url, { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                if (!dados || dados.ok !== true) {
                    nucleo.toast(dados && dados.mensagem ? dados.mensagem : 'Não foi possível carregar o acervo.', 'erro');
                    return;
                }
                livros = dados.livros || [];
                pagina = 1;
                render();
            })
            .catch(function () {
                nucleo.toast('Não foi possível falar com o servidor agora.', 'erro');
            });
    }

    function iniciar() {
        var form = elemento('formBusca');
        if (form) {
            form.addEventListener('submit', function (evento) {
                evento.preventDefault();
                carregar(elemento('campoBusca').value.trim());
            });
        }
        carregar('');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
