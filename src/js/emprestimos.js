(function () {
    'use strict';

    var nucleo = window.TPI2;
    if (!nucleo) {
        return;
    }

    var CHAVE_CARRINHO = 'tpi2_carrinho';

    function elemento(id) {
        return document.getElementById(id);
    }

    function lerCarrinho() {
        try {
            var bruto = sessionStorage.getItem(CHAVE_CARRINHO);
            var lista = bruto ? JSON.parse(bruto) : [];
            return Array.isArray(lista) ? lista : [];
        } catch (e) {
            return [];
        }
    }

    function salvarCarrinho(lista) {
        try {
            sessionStorage.setItem(CHAVE_CARRINHO, JSON.stringify(lista));
        } catch (e) {
            // sem sessionStorage: o carrinho vive so na memoria da pagina
        }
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

    function hojeISO() {
        var d = new Date();
        var mes = String(d.getMonth() + 1).padStart(2, '0');
        var dia = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + mes + '-' + dia;
    }

    function maxISO() {
        var d = new Date();
        d.setDate(d.getDate() + 7);
        var mes = String(d.getMonth() + 1).padStart(2, '0');
        var dia = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + mes + '-' + dia;
    }

    // ---------- busca de livros para o carrinho ----------

    function buscarLivros(termo) {
        var corpo = elemento('corpo-busca-emprestimo');
        var vazio = elemento('busca-vazia');
        corpo.textContent = '';

        var url = (nucleo.base ? nucleo.base + '/' : '') + 'php/biblioteca.php?q=' +
                  encodeURIComponent(termo || '');

        fetch(url, { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                if (!dados || dados.ok !== true) {
                    return;
                }
                vazio.hidden = dados.total > 0;
                dados.livros.forEach(function (livro) {
                    var tr = document.createElement('tr');
                    tr.appendChild(celula(livro.titulo));
                    tr.appendChild(celula(livro.autor));
                    tr.appendChild(celula(livro.categoria));
                    tr.appendChild(celula(livro.estoque > 0 ? livro.estoque : 'esgotado'));
                    var tdAcao = document.createElement('td');
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.textContent = 'Adicionar';
                    btn.disabled = !(livro.estoque > 0);
                    btn.addEventListener('click', function () {
                        adicionarAoCarrinho(livro);
                    });
                    tdAcao.appendChild(btn);
                    tr.appendChild(tdAcao);
                    corpo.appendChild(tr);
                });
            })
            .catch(function () {
                nucleo.toast('Não foi possível carregar o acervo.', 'erro');
            });
    }

    // ---------- carrinho ----------

    function adicionarAoCarrinho(livro) {
        var carrinho = lerCarrinho();
        for (var i = 0; i < carrinho.length; i++) {
            if (carrinho[i].livro_id === livro.id) {
                nucleo.toast('Esse livro já está no carrinho.', 'erro');
                return;
            }
        }
        carrinho.push({
            livro_id: livro.id,
            titulo: livro.titulo,
            autor: livro.autor,
            data_devolucao: maxISO()
        });
        salvarCarrinho(carrinho);
        renderCarrinho();
    }

    function removerDoCarrinho(livroId) {
        var carrinho = lerCarrinho().filter(function (item) {
            return item.livro_id !== livroId;
        });
        salvarCarrinho(carrinho);
        renderCarrinho();
    }

    function renderCarrinho() {
        var lista = elemento('carrinho-lista');
        var vazio = elemento('carrinho-vazio');
        var carrinho = lerCarrinho();
        lista.textContent = '';
        vazio.hidden = carrinho.length > 0;

        carrinho.forEach(function (item) {
            var linha = document.createElement('div');
            linha.className = 'tpi2-carrinho-item';

            var titulo = document.createElement('span');
            titulo.className = 'titulo';
            titulo.textContent = item.titulo + ' — ' + item.autor;

            var campoData = document.createElement('input');
            campoData.type = 'date';
            campoData.min = hojeISO();
            campoData.max = maxISO();
            campoData.value = item.data_devolucao;
            campoData.setAttribute('aria-label', 'Data de devolução de ' + item.titulo);
            campoData.addEventListener('change', function () {
                item.data_devolucao = campoData.value;
                salvarCarrinho(lerCarrinho().map(function (i) {
                    return i.livro_id === item.livro_id ? item : i;
                }));
            });

            var btnRemover = document.createElement('button');
            btnRemover.type = 'button';
            btnRemover.textContent = 'Remover';
            btnRemover.addEventListener('click', function () {
                removerDoCarrinho(item.livro_id);
            });

            linha.appendChild(titulo);
            linha.appendChild(campoData);
            linha.appendChild(btnRemover);
            lista.appendChild(linha);
        });
    }

    function aplicarDataUnica() {
        var valor = elemento('dataUnica').value;
        if (!valor) {
            nucleo.toast('Escolha uma data antes.', 'erro');
            return;
        }
        var carrinho = lerCarrinho();
        carrinho.forEach(function (item) {
            item.data_devolucao = valor;
        });
        salvarCarrinho(carrinho);
        renderCarrinho();
        nucleo.toast('Data de devolução aplicada a todos os livros do carrinho.');
    }

    // ---------- envio da solicitacao ----------

    // Antes de enviar, confere de novo no acervo se cada livro ainda existe,
    // esta disponivel e tem estoque (o servidor revalida; aqui o aviso e
    // imediato e o item sai do carrinho).
    function validarCarrinhoNoAcervo(carrinho) {
        var url = (nucleo.base ? nucleo.base + '/' : '') + 'php/biblioteca.php';
        return fetch(url, { method: 'GET', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                if (!dados || dados.ok !== true) {
                    return carrinho;
                }
                var noAcervo = {};
                dados.livros.forEach(function (livro) {
                    noAcervo[livro.id] = livro;
                });
                var validos = carrinho.filter(function (item) {
                    var livro = noAcervo[item.livro_id];
                    if (!livro || !(livro.estoque > 0)) {
                        nucleo.toast('"' + item.titulo + '" não está mais disponível e saiu do carrinho.', 'erro');
                        return false;
                    }
                    return true;
                });
                return validos;
            })
            .catch(function () {
                return carrinho;
            });
    }

    function enviarSolicitacao() {
        var carrinho = lerCarrinho();
        if (carrinho.length === 0) {
            nucleo.toast('Adicione pelo menos um livro ao carrinho.', 'erro');
            return;
        }

        var hoje = hojeISO();
        var max = maxISO();
        for (var i = 0; i < carrinho.length; i++) {
            if (!carrinho[i].data_devolucao || carrinho[i].data_devolucao < hoje || carrinho[i].data_devolucao > max) {
                nucleo.toast('Cada livro precisa de devolução entre hoje e ' + max + ' (máx. 7 dias).', 'erro');
                return;
            }
        }

        nucleo.sessaoServidor().then(function (sessao) {
            if (!sessao || !sessao.logado) {
                nucleo.toast('Faça login para enviar a solicitação.', 'erro');
                nucleo.popupLogin();
                return;
            }
            validarCarrinhoNoAcervo(carrinho).then(function (validos) {
                salvarCarrinho(validos);
                renderCarrinho();
                if (validos.length === 0) {
                    nucleo.toast('Nenhum livro do carrinho está disponível no acervo.', 'erro');
                    return;
                }
                enviarValidado(validos);
            });
        });
    }

    function enviarValidado(carrinho) {
        fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/csrf.php', {
            method: 'GET',
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (dadosCsrf) {
                var dados = new FormData();
                dados.set('csrf', dadosCsrf.csrf || '');
                dados.set('itens', JSON.stringify(carrinho.map(function (item) {
                    return { livro_id: item.livro_id, data_devolucao: item.data_devolucao };
                })));
                dados.set('observacao', elemento('observacaoSolicitacao').value.trim());

                return fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/emprestimo.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: dados
                }).then(function (r) {
                    return r.json().then(function (corpo) {
                        return { status: r.status, corpo: corpo };
                    });
                });
            })
            .then(function (resultado) {
                if (resultado.status === 200 && resultado.corpo.ok) {
                    nucleo.toast(resultado.corpo.mensagem);
                    salvarCarrinho([]);
                    renderCarrinho();
                    elemento('observacaoSolicitacao').value = '';
                    carregarMeusEmprestimos();
                } else {
                    nucleo.toast(resultado.corpo.mensagem || 'Não foi possível enviar.', 'erro');
                }
            })
            .catch(function () {
                nucleo.toast('Não foi possível falar com o servidor agora.', 'erro');
            });
    }

    // ---------- meus emprestimos ----------

    function carregarMeusEmprestimos() {
        var corpo = elemento('corpo-meus-emprestimos');
        var vazio = elemento('sem-emprestimos');
        corpo.textContent = '';

        fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/emprestimo.php', {
            method: 'GET',
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                if (!dados || dados.ok !== true) {
                    return;
                }
                vazio.hidden = dados.emprestimos.length > 0;
                dados.emprestimos.forEach(function (e) {
                    var tr = document.createElement('tr');
                    tr.appendChild(celula(e.livro_titulo));
                    tr.appendChild(celula(e.data_emprestimo));
                    tr.appendChild(celula(e.data_devolucao));
                    var tdStatus = document.createElement('td');
                    tdStatus.appendChild(badgeStatus(e.status));
                    tr.appendChild(tdStatus);
                    corpo.appendChild(tr);
                });
            })
            .catch(function () {
                nucleo.toast('Não foi possível carregar suas solicitações.', 'erro');
            });
    }

    function iniciar() {
        var aviso = elemento('tpi2-aviso-login');
        var conteudo = elemento('tpi2-conteudo-emprestimos');

        nucleo.sessaoServidor().then(function (sessao) {
            var logado = !!(sessao && sessao.logado);
            aviso.hidden = logado;
            conteudo.hidden = !logado;

            var titulo = elemento('titulo-emprestimos');
            if (titulo) {
                titulo.textContent = logado ? 'Meus Empréstimos' : 'Empréstimos';
            }

            if (!logado) {
                // Visitante abriu a aba de empréstimos: pede login na hora.
                nucleo.popupLogin();
                var btnAviso = elemento('btn-aviso-login');
                if (btnAviso) {
                    btnAviso.addEventListener('click', nucleo.popupLogin);
                }
                return;
            }
            buscarLivros('');
            renderCarrinho();
            carregarMeusEmprestimos();
        });

        var formBusca = elemento('formBuscaEmprestimo');
        if (formBusca) {
            formBusca.addEventListener('submit', function (evento) {
                evento.preventDefault();
                buscarLivros(elemento('campoBuscaEmprestimo').value.trim());
            });
        }

        var btnDataUnica = elemento('btnDataUnica');
        if (btnDataUnica) {
            btnDataUnica.addEventListener('click', aplicarDataUnica);
        }

        var btnEnviar = elemento('btnEnviarSolicitacao');
        if (btnEnviar) {
            btnEnviar.addEventListener('click', enviarSolicitacao);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
