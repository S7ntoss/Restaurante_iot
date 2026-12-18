'use strict';

(() => {
    const URL_ESTADO = 'api/estado.php';
    const INTERVALO_MS = 3000;
    const CLASSES_ALERTA = [
        'text-bg-danger',
        'text-bg-info',
        'text-bg-success',
        'text-bg-warning',
        'text-bg-secondary',
    ];

    const indicadorEstado = document.getElementById('estado-sync');
    const alertaErro = document.getElementById('alerta-erro-atuador');
    const camaraWrapper = document.getElementById('camara-wrapper');
    const camaraVazio = document.getElementById('camara-vazio');
    const horaCamara = document.getElementById('camara-hora');

    let emCurso = false;
    let temporizador = null;
    let versaoSync = 0;

    const atualizarIndicador = (texto, classe) => {
        if (!indicadorEstado) return;
        indicadorEstado.textContent = texto;
        indicadorEstado.className = `badge rounded-pill ${classe}`;
    };

    const mostrarErroAtuador = (mensagem) => {
        if (!alertaErro) return;
        if (mensagem) {
            alertaErro.textContent = mensagem;
            alertaErro.hidden = false;
        } else {
            alertaErro.textContent = '';
            alertaErro.hidden = true;
        }
    };

    const atualizarDispositivo = (id, info) => {
        // Atualiza tanto o cartão (Sensores/Atuadores) como a linha da Tabela Resumo
        const contentores = document.querySelectorAll(`[data-dispositivo="${id}"]`);

        contentores.forEach((contentor) => {
            const elValor = contentor.querySelector('[data-campo="valor"]');
            if (elValor) {
                elValor.textContent = info.texto_valor;
            }

            const elHora = contentor.querySelector('[data-campo="hora"]');
            if (elHora) {
                elHora.textContent = info.hora;
            }

            const elIcone = contentor.querySelector('[data-campo="icone"]');
            if (elIcone && elIcone.getAttribute('src') !== info.icone) {
                elIcone.setAttribute('src', info.icone);
            }

            const elAlerta = contentor.querySelector('[data-campo="alerta"]');
            if (elAlerta) {
                elAlerta.textContent = info.alerta_texto;
                elAlerta.classList.remove(...CLASSES_ALERTA);
                elAlerta.classList.add(info.alerta_classe);
            }

            const btnOn = contentor.querySelector('[data-btn-estado="ON"]');
            const btnOff = contentor.querySelector('[data-btn-estado="OFF"]');
            if (btnOn && btnOff) {
                const ligado = String(info.valor).toUpperCase() === 'ON';
                btnOn.classList.toggle('btn-success', ligado);
                btnOn.classList.toggle('btn-outline-success', !ligado);
                btnOff.classList.toggle('btn-danger', !ligado);
                btnOff.classList.toggle('btn-outline-danger', ligado);
            }
        });
    };

    const atualizarDispositivos = (dispositivos) => {
        Object.entries(dispositivos).forEach(([id, info]) => {
            atualizarDispositivo(id, info);
        });
    };

    const atualizarCamara = (camara) => {
        let imgCamara = document.getElementById('camara-imagem');

        if (!camara || !camara.existe) {
            if (imgCamara) imgCamara.hidden = true;
            if (camaraVazio) camaraVazio.hidden = false;
            if (horaCamara) horaCamara.textContent = 'Último envio: --';
            return;
        }

        // Cria o elemento <img> apenas quando existir uma captura válida
        if (!imgCamara && camaraWrapper) {
            imgCamara = document.createElement('img');
            imgCamara.id = 'camara-imagem';
            imgCamara.alt = 'Última imagem capturada pela webcam do restaurante';
            imgCamara.className = 'imagem-webcam img-fluid rounded';
            imgCamara.dataset.mtime = '0';
            camaraWrapper.appendChild(imgCamara);
        }

        const mtimeStr = String(camara.mtime);
        if (imgCamara) {
            if (imgCamara.dataset.mtime !== mtimeStr || !imgCamara.getAttribute('src')) {
                imgCamara.src = camara.url;
                imgCamara.dataset.mtime = mtimeStr;
            }
            imgCamara.hidden = false;
        }

        if (camaraVazio) {
            camaraVazio.hidden = true;
        }

        if (horaCamara) {
            horaCamara.textContent = `Último envio: ${camara.hora}`;
        }
    };

    const sincronizarDashboard = async () => {
        if (emCurso) return;
        emCurso = true;
        const versaoPedido = versaoSync;

        try {
            const resposta = await fetch(URL_ESTADO, {
                method: 'GET',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (resposta.status === 401) {
                clearInterval(temporizador);
                atualizarIndicador('Sessão expirada', 'text-bg-danger');
                return;
            }

            if (!resposta.ok) {
                throw new Error(`HTTP ${resposta.status}`);
            }

            const dados = await resposta.json();

            // Ignora respostas antigas se entretanto o gerente acabou de acionar um atuador
            if (versaoPedido !== versaoSync) return;

            atualizarDispositivos(dados.dispositivos);
            atualizarCamara(dados.camara);
            atualizarIndicador(`Ao vivo (${dados.servidor_hora.slice(11)})`, 'text-bg-success');
        } catch (erro) {
            atualizarIndicador('Sem ligação', 'text-bg-warning');
            console.error('Erro ao atualizar dashboard:', erro);
        } finally {
            emCurso = false;
        }
    };

    // Interceta os botões Ligar / Desligar para enviar sem recarregar a página
    document.querySelectorAll('.form-atuador').forEach((form) => {
        form.addEventListener('submit', async (evento) => {
            const botao = evento.submitter;
            if (!botao || !botao.value) return;

            evento.preventDefault();
            mostrarErroAtuador('');

            const botoes = form.querySelectorAll('button[type="submit"]');
            botoes.forEach((b) => { b.disabled = true; });

            const formData = new FormData(form);
            formData.set('novo_estado', botao.value);

            try {
                const resposta = await fetch(form.action || 'dashboard.php', {
                    method: 'POST',
                    body: formData,
                    cache: 'no-store',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const dados = await resposta.json();

                if (resposta.status === 401) {
                    clearInterval(temporizador);
                    atualizarIndicador('Sessão expirada', 'text-bg-danger');
                    mostrarErroAtuador(dados.erro || 'Sessão expirada.');
                    return;
                }

                if (!resposta.ok || !dados.ok) {
                    mostrarErroAtuador(dados.erro || 'Não foi possível alterar o estado do atuador.');
                    return;
                }

                versaoSync += 1;
                atualizarDispositivo(dados.id, dados.dispositivo);
                atualizarIndicador(`Ao vivo (${dados.servidor_hora.slice(11)})`, 'text-bg-success');
            } catch (erro) {
                mostrarErroAtuador('Erro de comunicação ao enviar comando para o atuador.');
                console.error('Erro no atuador:', erro);
            } finally {
                botoes.forEach((b) => { b.disabled = false; });
            }
        });
    });

    sincronizarDashboard();
    temporizador = setInterval(sincronizarDashboard, INTERVALO_MS);
})();
