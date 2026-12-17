/**
 * Script JavaScript nativo da plataforma Restaurante Inteligente (PSS · ESTG).
 * Filtra em tempo real os registos na página de histórico de todos os sensores e atuadores.
 */

'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const inputFiltro    = document.getElementById('filtro-historico');
    const btnLimpar      = document.getElementById('btn-limpar-filtro');
    const corpoTabela    = document.getElementById('corpo-tabela-historico');
    const contadorFiltro = document.getElementById('contador-filtro');

    if (!inputFiltro || !corpoTabela) {
        return;
    }

    const linhas = [...corpoTabela.querySelectorAll('tr')];
    const total  = linhas.length;

    const aplicarFiltro = () => {
        const termo = inputFiltro.value.trim().toLowerCase();
        let visiveis = 0;

        for (const linha of linhas) {
            const corresponde = termo === '' || linha.textContent.toLowerCase().includes(termo);
            linha.hidden = !corresponde;

            if (corresponde) {
                visiveis += 1;
            }
        }

        if (btnLimpar) {
            btnLimpar.hidden = termo === '';
        }

        if (contadorFiltro) {
            if (termo === '') {
                contadorFiltro.textContent = '';
            } else if (visiveis === 0) {
                contadorFiltro.textContent = 'Nenhum registo encontrado';
            } else {
                contadorFiltro.textContent = `A mostrar ${visiveis} de ${total} registos`;
            }
        }
    };

    inputFiltro.addEventListener('input', aplicarFiltro);

    btnLimpar?.addEventListener('click', () => {
        inputFiltro.value = '';
        aplicarFiltro();
        inputFiltro.focus();
    });
});
