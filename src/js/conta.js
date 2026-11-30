(function () {
    'use strict';

    var nucleo = window.TPI2;
    if (!nucleo) {
        return;
    }

    function elemento(id) {
        return document.getElementById(id);
    }

    function carregarDados() {
        fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/meus_dados.php', {
            method: 'GET',
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (dados) {
                if (!dados || dados.ok !== true || !dados.usuario) {
                    return;
                }
                var u = dados.usuario;
                var corpo = elemento('corpo-meus-dados');
                corpo.textContent = '';
                var campos = [
                    ['Nome', u.nome],
                    ['E-mail', u.email],
                    ['CPF', u.cpf],
                    ['Nascimento', u.data_nascimento],
                    ['Telefone', u.telefone || '—'],
                    ['Tipo', u.tipo_usuario],
                    ['Endereço', (u.endereco || '') + (u.complemento ? ', ' + u.complemento : '') +
                                 ' — ' + (u.cidade || '') + '/' + (u.estado || '') + ' — CEP ' + (u.cep || '')],
                    ['Observações', u.observacoes || '—'],
                    ['Cliente desde', u.criado_em]
                ];
                campos.forEach(function (par) {
                    var tr = document.createElement('tr');
                    var th = document.createElement('th');
                    th.textContent = par[0];
                    var td = document.createElement('td');
                    td.textContent = par[1] == null ? '' : String(par[1]);
                    tr.appendChild(th);
                    tr.appendChild(td);
                    corpo.appendChild(tr);
                });
            })
            .catch(function () {
                nucleo.toast('Não foi possível carregar seus dados.', 'erro');
            });
    }

    function iniciar() {
        var aviso = elemento('tpi2-aviso-login-conta');
        var conteudo = elemento('tpi2-conteudo-conta');

        nucleo.sessaoServidor().then(function (sessao) {
            var logado = !!(sessao && sessao.logado && sessao.tipo === 'usuario');
            aviso.hidden = logado;
            conteudo.hidden = !logado;
            if (!logado) {
                return;
            }
            carregarDados();

            var form = elemento('formExcluirConta');
            if (form) {
                // Exclusao em duas etapas: 1) confirmacao clara no pop-up
                // ("esta excluindo a conta, tem certeza?"); 2) so entao o
                // POST com senha + CSRF vai para php/excluir_conta.php.
                form.addEventListener('submit', function (evento) {
                    evento.preventDefault();
                    var senha = elemento('senhaExclusao').value;
                    if (!senha) {
                        nucleo.toast('Digite sua senha para confirmar.', 'erro');
                        return;
                    }
                    nucleo.modal({
                        titulo: 'Excluir minha conta',
                        texto: 'Você está excluindo a sua conta. Tem certeza disso? ' +
                               'Todos os seus dados e o histórico de empréstimos serão ' +
                               'apagados definitivamente (LGPD, art. 18, VI).',
                        perigo: true,
                        acoes: [
                            {
                                texto: 'Sim, excluir minha conta',
                                classe: 'tpi2-btn-perigo',
                                aoClicar: function () {
                                    enviarExclusao(senha);
                                }
                            },
                            { texto: 'Cancelar', classe: 'tpi2-btn-neutro' }
                        ]
                    });
                });
            }
        });
    }

    function enviarExclusao(senha) {
        fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/csrf.php', {
            method: 'GET',
            credentials: 'same-origin'
        })
            .then(function (r) { return r.json(); })
            .then(function (dadosCsrf) {
                var dados = new FormData();
                dados.set('csrf', dadosCsrf.csrf || '');
                dados.set('senha', senha);
                return fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/excluir_conta.php', {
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
                    nucleo.modal({
                        titulo: 'Conta excluída',
                        texto: resultado.corpo.mensagem || 'Sua conta e seus dados foram excluídos definitivamente.',
                        acoes: [{
                            texto: 'Ir para o início',
                            aoClicar: function () {
                                nucleo.sair();
                                location.href = (nucleo.base ? nucleo.base + '/' : '') + 'index.html';
                            }
                        }]
                    });
                } else {
                    nucleo.toast(resultado.corpo.mensagem || 'Não foi possível excluir.', 'erro');
                    elemento('senhaExclusao').value = '';
                }
            })
            .catch(function () {
                nucleo.toast('Não foi possível falar com o servidor agora.', 'erro');
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
