(function () {
    'use strict';

    var nucleo = window.TPI2;
    if (!nucleo) {
        return;
    }

    function elemento(id) {
        return document.getElementById(id);
    }

    // O cadastro exige pelo menos 17 anos: o navegador já trava a data e o
    // php/usuario.php revalida a idade de verdade (o JS é só UX).
    function aplicarLimiteNascimento() {
        var campo = elemento('data_nascimento');
        if (!campo) {
            return;
        }
        var limite = new Date();
        limite.setFullYear(limite.getFullYear() - 17);
        campo.max = limite.getFullYear() + '-' +
            String(limite.getMonth() + 1).padStart(2, '0') + '-' +
            String(limite.getDate()).padStart(2, '0');
        campo.title = 'É preciso ter pelo menos 17 anos para se cadastrar.';
    }

    function iniciar() {
        var form = elemento('form-cadastro');
        if (!form) {
            return;
        }
        aplicarLimiteNascimento();
        nucleo.mascararCPF(form.elements['cpf']);
        nucleo.mascararTelefone(form.elements['telefone']);

        form.addEventListener('submit', function (evento) {
            evento.preventDefault();
            nucleo.limparMascaras(form);

            fetch((nucleo.base ? nucleo.base + '/' : '') + 'php/usuario.php', {
                method: 'POST',
                credentials: 'same-origin',
                body: new FormData(form)
            })
                .then(function (resposta) {
                    return resposta.json().then(function (dados) {
                        return { status: resposta.status, dados: dados };
                    });
                })
                .then(function (resultado) {
                    var dados = resultado.dados || {};
                    if (resultado.status === 200 && dados.ok) {
                        // Pop-up de sucesso e, ao fechar, volta para a página inicial.
                        nucleo.modal({
                            titulo: 'Cadastro realizado',
                            texto: 'Seu cadastro foi feito com sucesso! Entre com e-mail e senha para pedir empréstimos.',
                            acoes: [{
                                texto: 'Ir para o início',
                                aoClicar: function () {
                                    location.href = (nucleo.base ? nucleo.base + '/' : '') + 'index.html';
                                }
                            }]
                        });
                        form.reset();
                    } else {
                        nucleo.toast(dados.mensagem || 'Não foi possível concluir o cadastro.', 'erro');
                    }
                })
                .catch(function () {
                    nucleo.toast('Não foi possível falar com o servidor agora.', 'erro');
                });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}());
