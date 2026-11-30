(function () {
    'use strict';

    var nucleo = window.TPI2;
    if (!nucleo) {
        return;
    }

    function elemento(id) {
        return document.getElementById(id);
    }

    function falharLogin(msg, campo) {
        nucleo.marcarErro(campo);
        nucleo.toast(msg, 'erro');
        var botao = elemento('btnEntrarUsuario');
        if (botao) {
            botao.disabled = false;
        }
        var senha = elemento('senhaLogin');
        if (senha) {
            senha.value = '';
            senha.focus();
        }
    }

    // Login unificado: envia para php/login_usuario.php, que aceita o admin
    // (credenciais do .env) e o usuario comum (tabela usuario). O tipo volta
    // na resposta e decide para onde o navegador vai.
    function entrar(identificador, senha) {
        var url = (nucleo.base ? nucleo.base + '/' : '') + 'php/login_usuario.php';
        var corpo = 'identificador=' + encodeURIComponent(identificador) +
                    '&senha=' + encodeURIComponent(senha);

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: corpo
        })
            .then(function (resposta) {
                return resposta.json().then(function (dados) {
                    return { status: resposta.status, dados: dados };
                });
            })
            .then(function (resultado) {
                if (resultado.status === 200 && resultado.dados.ok === true) {
                    // Confirma a sessao no servidor e aplica no menu (botao Admin
                    // aparece somente se o servidor devolver tipo=admin).
                    nucleo.sessaoServidor().then(function (sessao) {
                        if (!sessao || !sessao.logado) {
                            // O login respondeu 200 mas a sessao nao persistiu no
                            // servidor (em geral permissao do session.save_path).
                            falharLogin('Login aceito, mas a sessão não persistiu no servidor. Veja o error_log do Apache (session.save_path).', 'senhaLogin');
                            return;
                        }
                        nucleo.toast('Login realizado com sucesso!');
                        var destino = sessao.tipo === 'admin' ? 'admin.html' : 'index.html';
                        setTimeout(function () {
                            location.href = (nucleo.base ? nucleo.base + '/' : '') + destino;
                        }, 900);
                    });
                } else {
                    falharLogin(resultado.dados.mensagem || 'E-mail/usuário ou senha incorretos.', 'senhaLogin');
                }
            })
            .catch(function () {
                falharLogin('Não foi possível validar o acesso agora. Tente novamente.', 'senhaLogin');
            });
    }

    function iniciarLogin() {
        var form = elemento('formLoginUsuario');
        if (form) {
            form.addEventListener('submit', function (evento) {
                evento.preventDefault();

                var identificador = elemento('identificadorLogin').value.trim();
                var senha = elemento('senhaLogin').value;

                if (!identificador) {
                    falharLogin('Informe o e-mail ou usuário.', 'identificadorLogin');
                    return;
                }
                if (!senha) {
                    falharLogin('Informe a senha.', 'senhaLogin');
                    return;
                }

                var botao = elemento('btnEntrarUsuario');
                if (botao) {
                    botao.disabled = true;
                }
                nucleo.toast('Verificando credenciais...');
                entrar(identificador, senha);
            });
        }

        var botaoVoltar = elemento('btnVoltarLogin');
        if (botaoVoltar) {
            botaoVoltar.addEventListener('click', function () {
                nucleo.voltar();
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarLogin);
    } else {
        iniciarLogin();
    }
}());
