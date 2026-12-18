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

    // Texto de cada linha em minúsculas + termos pesquisáveis "valor" e "estado"
    const textos = linhas.map((l) => {
        const textoBase = l.textContent.toLowerCase().replace(/\s+/g, ' ').trim();
        const celulas = l.querySelectorAll('td');
        const colValorEstado = (celulas[2]?.textContent ?? '').trim();
        const colClassificacao = (celulas[3]?.textContent ?? '').trim();
        const termosExtra = [];

        if (/\d/.test(colValorEstado)) {
            termosExtra.push('valor');
        }

        if (
            colClassificacao !== '' ||
            /^(ligado|desligado|detetado|sem movimento)$/i.test(colValorEstado)
        ) {
            termosExtra.push('estado');
        }

        return `${textoBase} ${termosExtra.join(' ')}`.trim();
    });

    const escapar = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    // O termo só conta no início de uma palavra: "ligado" não apanha "desligado"
    const criarRegex = (termo) => {
        const inicioPalavra = /^[\p{L}\p{N}]/u.test(termo) ? '(?<![\\p{L}\\p{N}])' : '';
        return new RegExp(inicioPalavra + escapar(termo), 'u');
    };

    const aplicarFiltro = () => {
        const termo = inputFiltro.value.trim().toLowerCase().replace(/\s+/g, ' ');
        const regex = termo === '' ? null : criarRegex(termo);
        let visiveis = 0;

        linhas.forEach((linha, i) => {
            const corresponde = regex === null || regex.test(textos[i]);
            linha.hidden = !corresponde;

            if (corresponde) {
                visiveis += 1;
            }
        });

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
