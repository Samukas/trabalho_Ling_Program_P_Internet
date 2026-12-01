(function () {
    'use strict';

    var nucleo = window.TPI2;
    if (!nucleo) {
        return;
    }

    function elemento(id) {
        return document.getElementById(id);
    }

    function celula(texto) {
        var td = document.createElement('td');
        td.textContent = texto == null ? '' : String(texto);
        return td;
    }

    function badgeStatus(status) {
        var span = document.createElement('span');
        span.className = 'tpi2-badge tpi2-badge-' + (status || 'pendente');
        span.textContent = status || 'pendente';
        return span;
    }

    // Botoes da coluna "Acoes" lado a lado: sem esse agrupamento cada botao
    // vira um item de linha propria e a coluna fica empilhada.
    function caixaAcoes() {
        var caixa = document.createElement('div');
        caixa.className = 'tpi2-acoes';
        for (var i = 0; i < arguments.length; i++) {
            caixa.appendChild(arguments[i]);
        }
        return caixa;
    }

    function urlPhp(nome) {
        return (nucleo.base ? nucleo.base + '/' : '') + 'php/' + nome;
    }

    function buscarCsrf() {
        return fetch(urlPhp('csrf.php'), { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) { return dados && dados.csrf ? dados.csrf : ''; });
    }

    function postPhp(script, formData) {
        return buscarCsrf().then(function (token) {
            formData.set('csrf', token);
            return fetch(urlPhp(script), {
                method: 'POST',
                credentials: 'same-origin',
                body: formData
            }).then(function (r) {
                return r.json().then(function (corpo) {
                    return { status: r.status, corpo: corpo };
                });
            });
        });
    }

    // Aviso de "está excluindo... tem certeza?" antes de qualquer exclusão.
    function confirmarExclusao(descricao, aoConfirmar) {
        nucleo.modal({
            titulo: 'Excluir registro',
            texto: 'Você está excluindo ' + descricao + '. Tem certeza disso? ' +
                   'A exclusão é definitiva e não pode ser desfeita.',
            perigo: true,
            acoes: [
                { texto: 'Sim, excluir', classe: 'tpi2-btn-perigo', aoClicar: aoConfirmar },
                { texto: 'Cancelar', classe: 'tpi2-btn-neutro' }
            ]
        });
    }

    // Pop-up de resultado de cada ação do painel (criar, editar, excluir).
    function popResultado(resultado, aoConcluir) {
        var ok = resultado.status === 200 && resultado.corpo && resultado.corpo.ok;
        var mensagem = (resultado.corpo && resultado.corpo.mensagem) || 'Ação concluída.';
        nucleo.modal({
            titulo: ok ? 'Ação concluída' : 'Não foi possível concluir',
            texto: mensagem,
            perigo: !ok,
            acoes: [{ texto: 'OK', aoClicar: ok ? aoConcluir : null }]
        });
    }

    function nomeRegistro(recurso, item) {
        var texto = item.titulo || item.nome || '';
        return texto !== '' ? '"' + texto + '" (registro #' + item.id + ')' : 'o registro #' + item.id;
    }

    // ---------- resumo ----------

    function carregarResumo() {
        fetch(urlPhp('painel.php'), { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                var grid = elemento('tpi2-resumo-grid');
                grid.textContent = '';
                if (!dados || !dados.totais) {
                    grid.textContent = 'Resumo indisponível.';
                    return;
                }
                Object.keys(dados.totais).forEach(function (chave) {
                    var item = dados.totais[chave];
                    var caixa = document.createElement('div');
                    caixa.className = 'tpi2-resumo-item';
                    var numero = document.createElement('strong');
                    numero.textContent = item.total;
                    var rotulo = document.createElement('span');
                    rotulo.textContent = item.titulo;
                    caixa.appendChild(numero);
                    caixa.appendChild(rotulo);
                    grid.appendChild(caixa);
                });
                var pend = elemento('tpi2-pendentes');
                if (pend) {
                    pend.textContent = dados.pendentes > 0
                        ? 'Há ' + dados.pendentes + ' solicitação(ões) de empréstimo pendente(s) aguardando sua análise.'
                        : 'Nenhuma solicitação de empréstimo pendente.';
                }
            })
            .catch(function () {
                elemento('tpi2-resumo-grid').textContent = 'Não foi possível carregar o resumo agora.';
            });
    }

    // ---------- solicitacoes pendentes ----------

    function carregarSolicitacoes() {
        var corpo = elemento('corpo-solicitacoes');
        corpo.textContent = '';
        fetch(urlPhp('emprestimo.php') + '?status=pendente', { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                var vazio = elemento('sem-solicitacoes');
                if (!dados || dados.ok !== true) {
                    vazio.hidden = false;
                    vazio.textContent = 'Não foi possível carregar as solicitações.';
                    return;
                }
                vazio.hidden = dados.emprestimos.length > 0;
                dados.emprestimos.forEach(function (e) {
                    var tr = document.createElement('tr');
                    tr.appendChild(celula(e.usuario_nome + ' (' + e.usuario_email + ')'));
                    tr.appendChild(celula(e.livro_titulo));
                    tr.appendChild(celula(e.data_emprestimo));
                    tr.appendChild(celula(e.data_devolucao));
                    var tdStatus = document.createElement('td');
                    tdStatus.appendChild(badgeStatus(e.status));
                    tr.appendChild(tdStatus);

                    var tdAcoes = document.createElement('td');
                    var btnAprovar = document.createElement('button');
                    btnAprovar.type = 'button';
                    btnAprovar.className = 'tpi2-btn-aprovar';
                    btnAprovar.textContent = 'Aprovar';
                    btnAprovar.addEventListener('click', function () {
                        apreciar(e.id, 'aprovar');
                    });
                    var btnRecusar = document.createElement('button');
                    btnRecusar.type = 'button';
                    btnRecusar.className = 'tpi2-btn-perigo';
                    btnRecusar.textContent = 'Recusar';
                    btnRecusar.addEventListener('click', function () {
                        apreciar(e.id, 'recusar');
                    });
                    tdAcoes.appendChild(caixaAcoes(btnAprovar, btnRecusar));
                    tr.appendChild(tdAcoes);
                    corpo.appendChild(tr);
                });
            })
            .catch(function () {
                nucleo.toast('Não foi possível carregar as solicitações.', 'erro');
            });
    }

    function apreciar(id, acao) {
        var dados = new FormData();
        dados.set('id', String(id));
        dados.set('acao', acao);
        postPhp('aprovar_emprestimo.php', dados).then(function (resultado) {
            if (resultado.status === 200 && resultado.corpo.ok) {
                nucleo.toast(resultado.corpo.mensagem);
            } else {
                nucleo.toast(resultado.corpo.mensagem || 'Não foi possível processar.', 'erro');
            }
            carregarSolicitacoes();
            carregarResumo();
        });
    }

    // ---------- CRUD generico (usuarios, livros, autores, categorias) ----------

    var RECURSOS = {
        usuarios: {
            chave: 'usuarios',
            script: 'admin_usuarios.php',
            corpo: 'corpo-usuarios',
            form: 'form-admin-usuarios',
            tituloForm: 'titulo-form-usuarios',
            rotulo: 'o usuário',
            tituloNovo: 'Novo usuário',
            campos: ['nome', 'email', 'cpf', 'data_nascimento', 'telefone', 'tipo_usuario', 'cep',
                     'endereco', 'complemento', 'cidade', 'estado', 'senha', 'observacoes'],
            colunas: function (u) {
                return [u.nome, u.email, u.cpf, u.tipo_usuario, (u.cidade || '') + '/' + (u.estado || '')];
            }
        },
        livros: {
            chave: 'livros',
            script: 'admin_livros.php',
            corpo: 'corpo-livros',
            form: 'form-admin-livros',
            tituloForm: 'titulo-form-livros',
            rotulo: 'o livro',
            tituloNovo: 'Novo livro',
            // autor e categoria nao fazem parte do formulario do livro: o
            // vinculo e feito nas abas Autores e Categorias (via livro_id).
            campos: ['titulo', 'isbn', 'editora', 'edicao', 'ano_publicacao', 'numero_paginas',
                     'idioma', 'sinopse', 'estoque', 'disponivel_emprestimo'],
            colunas: function (l) {
                return [l.titulo, l.autor || '—', l.isbn, l.categoria || '—', l.estoque];
            }
        },
        autores: {
            chave: 'autores',
            script: 'admin_autores.php',
            corpo: 'corpo-autores',
            form: 'form-admin-autores',
            tituloForm: 'titulo-form-autores',
            rotulo: 'o autor',
            tituloNovo: 'Novo autor',
            campos: ['nome', 'nacionalidade', 'data_nascimento', 'email', 'biografia', 'livro_id'],
            colunas: function (a) {
                return [a.nome, a.nacionalidade, a.email, a.livros || '—'];
            }
        },
        categorias: {
            chave: 'categorias',
            script: 'admin_categorias.php',
            corpo: 'corpo-categorias',
            form: 'form-admin-categorias',
            tituloForm: 'titulo-form-categorias',
            rotulo: 'a categoria',
            tituloNovo: 'Nova categoria',
            campos: ['nome', 'descricao', 'codigo', 'status', 'localizacao', 'livro_id'],
            colunas: function (c) {
                return [c.nome, c.codigo, c.status, c.localizacao, c.livros || '—'];
            }
        }
    };

    function limparForm(recurso) {
        var form = elemento(recurso.form);
        form.reset();
        form.elements.acao.value = 'criar';
        form.elements.id.value = '';
        var senha = form.elements.senha;
        if (senha) {
            senha.required = true;
        }
        ocultarCapaAtual(form);
        elemento(recurso.tituloForm).textContent = recurso.tituloNovo || 'Novo registro';
    }

    function ocultarCapaAtual(form) {
        var caixa = elemento('campo-capa-atual');
        if (caixa) {
            caixa.hidden = true;
            var remover = form.elements['remover_capa'];
            if (remover) {
                remover.checked = false;
            }
        }
    }

    function preencherForm(recurso, item) {
        var form = elemento(recurso.form);
        form.elements.acao.value = 'editar';
        form.elements.id.value = item.id;
        recurso.campos.forEach(function (campo) {
            var el = form.elements[campo];
            if (!el) {
                return;
            }
            if (el.type === 'checkbox') {
                el.checked = Number(item[campo]) === 1;
            } else {
                el.value = item[campo] == null ? '' : item[campo];
            }
        });
        var senha = form.elements.senha;
        if (senha) {
            senha.required = false;
            senha.value = '';
        }

        // Pre-seleciona o livro ja vinculado (abas Autores e Categorias).
        if (recurso.chave === 'autores' || recurso.chave === 'categorias') {
            var selectLivro = form.elements['livro_id'];
            if (selectLivro) {
                selectLivro.value = idLivroVinculado(recurso, item);
                if (selectLivro.selectedIndex === -1) {
                    selectLivro.selectedIndex = 0;
                }
            }
        }

        // Prévia da capa gravada (só no formulário de livros).
        if (recurso.chave === 'livros') {
            var arquivoCapa = form.elements['capa'];
            if (arquivoCapa) {
                arquivoCapa.value = '';
            }
            var caixa = elemento('campo-capa-atual');
            if (caixa) {
                var temCapa = !!(item.capa && item.capa !== '');
                caixa.hidden = !temCapa;
                if (temCapa) {
                    elemento('preview-capa').src = urlPhp('capa.php?id=' + item.id);
                }
                var remover = form.elements['remover_capa'];
                if (remover) {
                    remover.checked = false;
                }
            }
        }

        elemento(recurso.tituloForm).textContent = 'Editando ' + nomeRegistro(recurso, item);
        form.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function carregarLista(chave) {
        var recurso = RECURSOS[chave];
        var corpo = elemento(recurso.corpo);
        corpo.textContent = '';

        fetch(urlPhp(recurso.script), { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                var lista = dados && dados.ok ? (dados[chave] || []) : [];
                lista.forEach(function (item) {
                    var tr = document.createElement('tr');
                    recurso.colunas(item).forEach(function (valor) {
                        tr.appendChild(celula(valor));
                    });
                    var tdAcoes = document.createElement('td');
                    var btnEditar = document.createElement('button');
                    btnEditar.type = 'button';
                    btnEditar.className = 'tpi2-btn-secundario';
                    btnEditar.textContent = 'Editar';
                    btnEditar.addEventListener('click', function () {
                        preencherForm(recurso, item);
                    });
                    var btnExcluir = document.createElement('button');
                    btnExcluir.type = 'button';
                    btnExcluir.className = 'tpi2-btn-perigo';
                    btnExcluir.textContent = 'Excluir';
                    btnExcluir.addEventListener('click', function () {
                        confirmarExclusao(recurso.rotulo + ' ' + nomeRegistro(recurso, item), function () {
                            var dados = new FormData();
                            dados.set('acao', 'excluir');
                            dados.set('id', String(item.id));
                            postPhp(recurso.script, dados).then(function (resultado) {
                                popResultado(resultado, function () {
                                    carregarLista(chave);
                                    carregarResumo();
                                });
                            });
                        });
                    });
                    tdAcoes.appendChild(caixaAcoes(btnEditar, btnExcluir));
                    tr.appendChild(tdAcoes);
                    corpo.appendChild(tr);
                });
            })
            .catch(function () {
                nucleo.toast('Não foi possível carregar a lista.', 'erro');
            });
    }

    // ---------- vinculo livro <-> autores/categorias ----------

    // Copia local da lista de livros (do admin_livros.php): alimenta os
    // selects "Livro a vincular" das abas Autores e Categorias e permite
    // pre-selecionar o livro ja vinculado ao editar.
    var livrosCache = [];

    function popularSelectLivros(livros) {
        ['select-livro-autores', 'select-livro-categorias'].forEach(function (id) {
            var sel = elemento(id);
            if (!sel) {
                return;
            }
            var valorAtual = sel.value;
            sel.options.length = 1; // mantem so a opcao "— Nenhum vínculo —"
            livros.forEach(function (l) {
                var opt = document.createElement('option');
                opt.value = String(l.id);
                opt.textContent = l.titulo + ' (' + l.isbn + ')';
                sel.appendChild(opt);
            });
            sel.value = valorAtual;
            if (sel.selectedIndex === -1) {
                sel.selectedIndex = 0;
            }
        });
    }

    function carregarLivrosParaVinculo() {
        return fetch(urlPhp('admin_livros.php'), { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                livrosCache = dados && dados.ok ? (dados.livros || []) : [];
                popularSelectLivros(livrosCache);
                return livrosCache;
            })
            .catch(function () {
                return livrosCache;
            });
    }

    // Livro atualmente vinculado (para pre-selecionar no editar): autor casa
    // pelo nome (livro.autor = autor.nome) e categoria pelo codigo
    // (livro.categoria = categoria.codigo).
    function idLivroVinculado(recurso, item) {
        var propriedade = recurso.chave === 'autores' ? 'autor' : 'categoria';
        var valor = recurso.chave === 'autores' ? item.nome : item.codigo;
        var vinculado = livrosCache.filter(function (l) {
            return (l[propriedade] || '') === (valor || '');
        })[0];
        return vinculado ? String(vinculado.id) : '';
    }

    function iniciarCrud() {
        Object.keys(RECURSOS).forEach(function (chave) {
            var recurso = RECURSOS[chave];
            var form = elemento(recurso.form);

            form.addEventListener('submit', function (evento) {
                evento.preventDefault();
                nucleo.limparMascaras(form);
                postPhp(recurso.script, new FormData(form)).then(function (resultado) {
                    var ok = resultado.status === 200 && resultado.corpo.ok;
                    if (!ok) {
                        nucleo.toast(resultado.corpo.mensagem || 'Não foi possível salvar.', 'erro');
                        return;
                    }
                    popResultado(resultado, function () {
                        limparForm(recurso);
                        carregarLista(chave);
                        carregarResumo();
                        // Atualiza selects e cache de vinculo: criar/editar
                        // livro muda as opcoes; criar/editar autor/categoria
                        // muda o vinculo gravado no livro.
                        if (chave !== 'usuarios') {
                            carregarLivrosParaVinculo();
                        }
                    });
                });
            });

            var btnLimpar = form.querySelector('[data-limpar]');
            if (btnLimpar) {
                btnLimpar.addEventListener('click', function () {
                    limparForm(recurso);
                });
            }

            carregarLista(chave);
        });
    }

    // ---------- abas ----------

    function iniciarAbas() {
        var botoes = document.querySelectorAll('#abas-gerencia button');
        botoes.forEach(function (btn) {
            btn.addEventListener('click', function () {
                botoes.forEach(function (b) { b.classList.remove('ativa'); });
                btn.classList.add('ativa');
                ['usuarios', 'livros', 'autores', 'categorias'].forEach(function (aba) {
                    elemento('aba-' + aba).hidden = aba !== btn.dataset.aba;
                });
            });
        });
    }

    // ---------- inicio ----------

    function iniciarAdmin() {
        nucleo.sessaoServidor().then(function (sessao) {
            var admin = !!(sessao && sessao.logado && sessao.tipo === 'admin');
            elemento('tpi2-acesso-negado').hidden = admin;
            elemento('tpi2-painel').hidden = !admin;
            if (!admin) {
                return;
            }

            carregarResumo();
            carregarSolicitacoes();
            carregarLivrosParaVinculo();
            iniciarCrud();
            iniciarAbas();

            var formUsuarios = elemento('form-admin-usuarios');
            if (formUsuarios) {
                nucleo.mascararCPF(formUsuarios.elements['cpf']);
                nucleo.mascararTelefone(formUsuarios.elements['telefone']);
                var nascimento = formUsuarios.elements['data_nascimento'];
                if (nascimento) {
                    var limite = new Date();
                    limite.setFullYear(limite.getFullYear() - 17);
                    nascimento.max = limite.getFullYear() + '-' +
                        String(limite.getMonth() + 1).padStart(2, '0') + '-' +
                        String(limite.getDate()).padStart(2, '0');
                    nascimento.title = 'É preciso ter pelo menos 17 anos.';
                }
            }

            var btnRecarregar = elemento('btn-recarregar-solicitacoes');
            if (btnRecarregar) {
                btnRecarregar.addEventListener('click', function () {
                    carregarSolicitacoes();
                    carregarResumo();
                });
            }

            var btnSair = elemento('btnSairAdmin');
            if (btnSair) {
                btnSair.addEventListener('click', function () {
                    nucleo.sair();
                    nucleo.encerrarSessaoServidor().then(function () {
                        nucleo.sessaoServidor().then(function () {
                            location.href = (nucleo.base ? nucleo.base + '/' : '') + 'index.html';
                        });
                    });
                });
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarAdmin);
    } else {
        iniciarAdmin();
    }
}());
