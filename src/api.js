// Comunicação com a API (pasta /server) + utilitários usados pelas telas.
const CHAVE = 'arquibooks_token'
const CHAVE_USUARIO = 'arquibooks_usuario'
export const CHAVE_COPIA = 'arquibooks_copia_local' // cópia do backup guardada no navegador (src/utils/backup.js)

export const getToken = () => localStorage.getItem(CHAVE)

export function getUsuario() {
  try {
    return JSON.parse(localStorage.getItem(CHAVE_USUARIO)) || null
  } catch {
    return null
  }
}

export function salvarSessao(token, usuario) {
  localStorage.setItem(CHAVE, token)
  localStorage.setItem(CHAVE_USUARIO, JSON.stringify(usuario))
}

export function limparSessao() {
  localStorage.removeItem(CHAVE)
  localStorage.removeItem(CHAVE_USUARIO)
  localStorage.removeItem(CHAVE_COPIA) // dados pessoais não ficam no navegador depois de sair
}

export async function api(metodo, caminho, corpo) {
  const token = getToken()
  let res
  try {
    res = await fetch('/api' + caminho, {
      method: metodo,
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: 'Bearer ' + token } : {}),
      },
      body: corpo ? JSON.stringify(corpo) : undefined,
    })
  } catch {
    throw new Error('Não foi possível falar com o servidor.')
  }
  let dados = null
  try {
    dados = await res.json()
  } catch {
    // resposta sem JSON
  }
  if (res.status === 401 && token) {
    limparSessao()
    window.location.assign('/')
  }
  if (!res.ok) throw new Error(dados?.erro || `Erro ${res.status}`)
  return dados
}

// tipos de pessoa que podem pegar livros (o servidor valida a mesma lista)
export const TIPOS_PESSOA = ['Aluno', 'Professor', 'Funcionário', 'Visitante']

export const get = (c) => api('GET', c)
export const post = (c, b) => api('POST', c, b || {})
export const put = (c, b) => api('PUT', c, b)
export const del = (c) => api('DELETE', c)

// '2026-06-09' -> '09/06/2026'
export function fmtData(iso) {
  if (!iso) return '---'
  const [y, m, d] = String(iso).slice(0, 10).split('-')
  return `${d}/${m}/${y}`
}

export const moeda = (v) => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })

export function normalizar(t) {
  return String(t ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
}

// texto + classe do badge para o status de um empréstimo
export function statusEmprestimo(status, { ativoComoEmprestado = false } = {}) {
  switch (status) {
    case 'atrasado':
      return { texto: 'Atrasado', badge: 'badge-atrasado' }
    case 'vencendo':
      return { texto: 'Vencendo', badge: 'badge-vencendo' }
    case 'devolvido':
      return { texto: 'Devolvido', badge: 'badge-disponivel' }
    default:
      return ativoComoEmprestado
        ? { texto: 'Emprestado', badge: 'badge-emprestado' }
        : { texto: 'No prazo', badge: 'badge-no-prazo' }
  }
}

// status de um livro do acervo
export function statusLivro(s) {
  if (s === 'Disponível') return 'badge-disponivel'
  if (s === 'Emprestado') return 'badge-emprestado'
  if (s === 'Avariado') return 'badge-vencendo'
  return 'badge-bloqueado' // Extraviado e demais
}
