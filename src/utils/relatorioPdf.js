/**
 * Exportação de relatórios em PDF
 * ================================
 *
 * Como funciona
 * -------------
 * O ArquiBooks não gera o PDF "na mão": ele usa a impressão do próprio navegador
 * (window.print) e o usuário escolhe "Salvar como PDF" como destino. Isso evita
 * dependências extras e mantém o PDF idêntico ao que aparece na tela.
 *
 * O resultado fica bom por causa de duas peças que trabalham juntas:
 *   1. Este arquivo      -> define o nome do arquivo e dispara a impressão.
 *   2. src/assets/print.css -> define o layout do papel (A4, cabeçalho, quebras de página).
 *
 * Como usar em outra tela (ex.: Livros, Empréstimos)
 * -------------------------------------------------
 *   import { dataHoraBR, exportarPdf } from '../utils/relatorioPdf'
 *
 *   // 1) preencha os dados que só aparecem no papel (ex.: data de emissão)
 *   emitidoEm.value = dataHoraBR()
 *   await nextTick()                       // espera o Vue atualizar o cabeçalho
 *   // 2) abra a janela de impressão / salvar PDF
 *   exportarPdf('Relatório de Livros')
 *
 * No template, use as classes de print.css:
 *   .so-impressao  -> só aparece no PDF (cabeçalho do relatório, títulos de seção, rodapé)
 *   .nao-imprimir  -> some no PDF (botões, filtros, campos de busca)
 *   .evitar-quebra -> impede que o bloco seja cortado entre duas páginas
 */

/** Nome do sistema, usado no início do nome do arquivo PDF. */
export const NOME_SISTEMA = 'ArquiBooks'

/**
 * Data e hora no formato brasileiro.
 * @param {Date} [data] - padrão: agora
 * @returns {string} ex.: "31/10/2026 14:05"
 */
export function dataHoraBR(data = new Date()) {
  return data.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).replace(',', '')
}

/**
 * Monta o nome sugerido para o arquivo PDF.
 * Os navegadores usam o título da página (document.title) como nome padrão ao salvar.
 * Caracteres que o Windows não aceita em nomes de arquivo (\ / : * ? " < > |) são removidos.
 *
 * @param {string} titulo - ex.: "Relatório do Dashboard - Outubro 2026"
 * @returns {string} ex.: "ArquiBooks - Relatório do Dashboard - Outubro 2026"
 */
export function nomeArquivoPdf(titulo) {
  const limpo = String(titulo || 'Relatório').replace(/[\\/:*?"<>|]/g, '').trim()
  return `${NOME_SISTEMA} - ${limpo}`
}

/**
 * Abre a janela de impressão do navegador já com o nome do arquivo ajustado.
 * O título original da página é restaurado quando a janela é fechada (evento "afterprint").
 *
 * @param {string} titulo - título do relatório (vira o nome sugerido do PDF)
 */
export function exportarPdf(titulo) {
  const tituloOriginal = document.title
  document.title = nomeArquivoPdf(titulo)

  const restaurar = () => {
    document.title = tituloOriginal
    window.removeEventListener('afterprint', restaurar)
  }
  window.addEventListener('afterprint', restaurar)

  window.print()
}
