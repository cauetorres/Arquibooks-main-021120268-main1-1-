// Prepara a imagem da capa do livro: valida o arquivo e reduz para no máximo 700 px (JPEG), em memória,
// antes de enviar ao servidor. Assim a capa fica leve mesmo que a foto original seja grande.
export const MAX_ORIGINAL_BYTES = 2 * 1024 * 1024
const MAX_LADO = 700

export function lerCapa(arquivo) {
  return new Promise((resolve, reject) => {
    if (!['image/jpeg', 'image/png'].includes(arquivo.type)) {
      reject(new Error('Escolha uma imagem JPG ou PNG.'))
      return
    }
    if (arquivo.size > MAX_ORIGINAL_BYTES) {
      reject(new Error('A imagem pode ter no máximo 2 MB.'))
      return
    }
    const url = URL.createObjectURL(arquivo)
    const img = new Image()
    img.onload = () => {
      const escala = Math.min(1, MAX_LADO / Math.max(img.width, img.height))
      const canvas = document.createElement('canvas')
      canvas.width = Math.max(1, Math.round(img.width * escala))
      canvas.height = Math.max(1, Math.round(img.height * escala))
      const ctx = canvas.getContext('2d')
      ctx.fillStyle = '#fff' // PNG com fundo transparente vira branco no JPEG
      ctx.fillRect(0, 0, canvas.width, canvas.height)
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
      URL.revokeObjectURL(url)
      resolve(canvas.toDataURL('image/jpeg', 0.85))
    }
    img.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('Não foi possível ler essa imagem.'))
    }
    img.src = url
  })
}
