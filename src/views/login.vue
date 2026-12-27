<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { post, salvarSessao } from '../api'
import logo from '../assets/logo_icon.png'

const router = useRouter()

const modo = ref('login') // 'login' ou 'cadastro'
const erro = ref('')
const aviso = ref('')
const carregando = ref(false)
const mostrarSenha = ref(false) // olho do campo de senha
const mostrarConfirmar = ref(false) // olho do campo "Confirmar senha" (cadastro)

// campos do login
const email = ref('')
const senha = ref('')

// campos do cadastro
const nome = ref('')
const emailCadastro = ref('')
const senhaCadastro = ref('')
const confirmarSenha = ref('')

function trocarModo(m) {
  modo.value = m
  erro.value = ''
  aviso.value = ''
  mostrarSenha.value = false
  mostrarConfirmar.value = false
}

async function entrar() {
  erro.value = ''
  aviso.value = ''
  carregando.value = true
  try {
    const r = await post('/auth/login', { email: email.value, senha: senha.value })
    salvarSessao(r.token, r.usuario)
    router.push('/dashboard')
  } catch (e) {
    erro.value = e.message
  } finally {
    carregando.value = false
  }
}

async function cadastrar() {
  erro.value = ''
  if (senhaCadastro.value !== confirmarSenha.value) {
    erro.value = 'As senhas não coincidem!'
    return
  }
  carregando.value = true
  try {
    await post('/auth/cadastro', {
      nome: nome.value,
      email: emailCadastro.value,
      senha: senhaCadastro.value,
    })
    email.value = emailCadastro.value
    senha.value = ''
    aviso.value = 'Cadastro realizado! Faça login.'
    modo.value = 'login'
  } catch (e) {
    erro.value = e.message
  } finally {
    carregando.value = false
  }
}
</script>

<template>
  <div class="lg-pagina">
    <!-- Lado da identidade da biblioteca -->
    <aside class="lg-marca">
      <div class="lg-marca-conteudo">
        <div class="lg-logo"><img :src="logo" alt="Logotipo do ArquiBooks" /></div>
        <h1>ArquiBooks</h1>
        <p class="lg-sub">Sistema de Gestão de Biblioteca</p>
        <span class="lg-selo">Biblioteca Escolar · ETEC</span>

        <ul class="lg-recursos">
          <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.600 5.600L20.700 7.800l-1.400-1.400-9.800 9.800Z"/></svg><span>Empréstimos e devoluções sem papel</span></li>
          <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.600 5.600L20.700 7.800l-1.400-1.400-9.800 9.800Z"/></svg><span>Acervo e alunos sempre organizados</span></li>
          <li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9.5 16.2 5.3 12l-1.4 1.4 5.600 5.600L20.700 7.800l-1.400-1.400-9.800 9.800Z"/></svg><span>Avisos de devolução por e-mail</span></li>
        </ul>
      </div>
      <p class="lg-rodape">Leitura, estudo e conhecimento ao alcance de todos.</p>
    </aside>

    <!-- Formulários -->
    <main class="lg-painel">
      <div class="lg-cartao">
        <div class="lg-cartao-marca">
          <img :src="logo" alt="" />
          <div><strong>ArquiBooks</strong><small>Biblioteca Escolar · ETEC</small></div>
        </div>

        <!-- FORMULÁRIO DE LOGIN -->
        <form v-if="modo === 'login'" @submit.prevent="entrar">
          <h2>Bem-vindo(a)!</h2>
          <p class="lg-intro">Entre com a sua conta para acessar a biblioteca.</p>

          <div v-if="aviso" class="lg-aviso ok" role="status">{{ aviso }}</div>
          <div v-if="erro" class="lg-aviso erro" role="alert">{{ erro }}</div>

        <div class="lg-campo">
          <label for="lg-email">E-mail</label>
          <div class="lg-entrada">
            <svg class="lg-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4h13A2.5 2.5 0 0 1 21 6.5v11a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5v-11Zm2.2-.3 6.8 5.3 6.8-5.3a.5.5 0 0 0-.3-.2H5.5a.5.5 0 0 0-.3.2ZM19.5 8.1l-6.9 5.4a1 1 0 0 1-1.2 0L4.5 8.1v9.4a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1V8.1Z"/></svg>
            <input id="lg-email" v-model="email" type="email" class="lg-input" autocomplete="username" required />
          </div>
        </div>
        <div class="lg-campo">
          <label for="lg-senha">Senha</label>
          <div class="lg-entrada">
            <svg class="lg-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Zm3 4a1.5 1.5 0 0 1 .75 2.8V18h-1.5v-1.2A1.5 1.5 0 0 1 12 14Z"/></svg>
            <input id="lg-senha" v-model="senha" :type="mostrarSenha ? 'text' : 'password'" class="lg-input" autocomplete="current-password" required />
          <button type="button" class="lg-olho" :aria-label="mostrarSenha ? 'Ocultar senha' : 'Mostrar senha'" @click="mostrarSenha = !mostrarSenha">
            <template v-if="mostrarSenha"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.3 2.3 2 3.6l3 3C3.5 7.9 2.2 9.6 1.2 11.4a1.2 1.2 0 0 0 0 1.2C2.7 15 6.5 19 12 19c1.8 0 3.4-.4 4.8-1.1l3.6 3.6 1.3-1.3L3.3 2.3ZM12 17c-4.100 0-7.200-2.800-8.800-5 .8-1.100 1.900-2.300 3.300-3.200l2.100 2.100A4 4 0 0 0 14.100 15.400l1.500 1.500c-1.100.4-2.300.6-3.600.6Zm0-12c-1 0-2 .1-2.900.4l1.700 1.700a4 4 0 0 1 5.100 5.100l2.700 2.700c1.500-1.100 2.600-2.400 3.200-3.400C19.100 8.800 15.700 5 12 5Z"/></svg></template><template v-else><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5C6.5 5 2.7 9 1.2 11.4a1.2 1.2 0 0 0 0 1.2C2.7 15 6.5 19 12 19s9.3-4 10.8-6.4a1.2 1.2 0 0 0 0-1.2C21.3 9 17.5 5 12 5Zm0 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm0-6a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/></svg></template>
          </button>
          </div>
        </div>

          <button type="submit" class="lg-botao" :disabled="carregando">{{ carregando ? 'Entrando...' : 'Entrar' }}</button>

          <p class="lg-troca">
            Não tem conta?
            <a href="#" @click.prevent="trocarModo('cadastro')">Cadastre-se</a>
          </p>
        </form>

        <!-- FORMULÁRIO DE CADASTRO -->
        <form v-else @submit.prevent="cadastrar">
          <h2>Criar conta</h2>
          <p class="lg-intro">Preencha os dados abaixo para acessar o sistema.</p>

          <div v-if="erro" class="lg-aviso erro" role="alert">{{ erro }}</div>

        <div class="lg-campo">
          <label for="lg-nome">Nome</label>
          <div class="lg-entrada">
            <svg class="lg-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10Zm0 2c-4.4 0-8 2.2-8 5v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1c0-2.8-3.6-5-8-5Z"/></svg>
            <input id="lg-nome" v-model="nome" type="text" class="lg-input" autocomplete="name" required />
          </div>
        </div>
        <div class="lg-campo">
          <label for="lg-email-cad">E-mail</label>
          <div class="lg-entrada">
            <svg class="lg-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4h13A2.5 2.5 0 0 1 21 6.5v11a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5v-11Zm2.2-.3 6.8 5.3 6.8-5.3a.5.5 0 0 0-.3-.2H5.5a.5.5 0 0 0-.3.2ZM19.5 8.1l-6.9 5.4a1 1 0 0 1-1.2 0L4.5 8.1v9.4a1 1 0 0 0 1 1h13a1 1 0 0 0 1-1V8.1Z"/></svg>
            <input id="lg-email-cad" v-model="emailCadastro" type="email" class="lg-input" autocomplete="email" required />
          </div>
        </div>
        <div class="lg-campo">
          <label for="lg-senha-cad">Senha</label>
          <div class="lg-entrada">
            <svg class="lg-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Zm3 4a1.5 1.5 0 0 1 .75 2.8V18h-1.5v-1.2A1.5 1.5 0 0 1 12 14Z"/></svg>
            <input id="lg-senha-cad" v-model="senhaCadastro" :type="mostrarSenha ? 'text' : 'password'" class="lg-input" autocomplete="new-password" required />
          <button type="button" class="lg-olho" :aria-label="mostrarSenha ? 'Ocultar senha' : 'Mostrar senha'" @click="mostrarSenha = !mostrarSenha">
            <template v-if="mostrarSenha"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.3 2.3 2 3.6l3 3C3.5 7.9 2.2 9.6 1.2 11.4a1.2 1.2 0 0 0 0 1.2C2.7 15 6.5 19 12 19c1.8 0 3.4-.4 4.8-1.1l3.6 3.6 1.3-1.3L3.3 2.3ZM12 17c-4.100 0-7.200-2.800-8.800-5 .8-1.100 1.900-2.300 3.300-3.200l2.100 2.100A4 4 0 0 0 14.100 15.400l1.500 1.500c-1.100.4-2.300.6-3.600.6Zm0-12c-1 0-2 .1-2.900.4l1.700 1.700a4 4 0 0 1 5.100 5.100l2.700 2.700c1.500-1.100 2.600-2.400 3.200-3.400C19.100 8.800 15.700 5 12 5Z"/></svg></template><template v-else><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5C6.5 5 2.7 9 1.2 11.4a1.2 1.2 0 0 0 0 1.2C2.7 15 6.5 19 12 19s9.3-4 10.8-6.4a1.2 1.2 0 0 0 0-1.2C21.3 9 17.5 5 12 5Zm0 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm0-6a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/></svg></template>
          </button>
          </div>
        </div>
        <div class="lg-campo">
          <label for="lg-conf">Confirmar senha</label>
          <div class="lg-entrada">
            <svg class="lg-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Zm3 4a1.5 1.5 0 0 1 .75 2.8V18h-1.5v-1.2A1.5 1.5 0 0 1 12 14Z"/></svg>
            <input id="lg-conf" v-model="confirmarSenha" :type="mostrarConfirmar ? 'text' : 'password'" class="lg-input" autocomplete="new-password" required />
          <button type="button" class="lg-olho" :aria-label="mostrarConfirmar ? 'Ocultar senha' : 'Mostrar senha'" @click="mostrarConfirmar = !mostrarConfirmar">
            <template v-if="mostrarConfirmar"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.3 2.3 2 3.6l3 3C3.5 7.9 2.2 9.6 1.2 11.4a1.2 1.2 0 0 0 0 1.2C2.7 15 6.5 19 12 19c1.8 0 3.4-.4 4.8-1.1l3.6 3.6 1.3-1.3L3.3 2.3ZM12 17c-4.100 0-7.200-2.800-8.800-5 .8-1.100 1.900-2.300 3.300-3.200l2.100 2.100A4 4 0 0 0 14.100 15.400l1.500 1.500c-1.100.4-2.300.6-3.600.6Zm0-12c-1 0-2 .1-2.900.4l1.700 1.700a4 4 0 0 1 5.100 5.100l2.700 2.700c1.500-1.100 2.600-2.400 3.200-3.400C19.100 8.800 15.700 5 12 5Z"/></svg></template><template v-else><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5C6.5 5 2.7 9 1.2 11.4a1.2 1.2 0 0 0 0 1.2C2.7 15 6.5 19 12 19s9.3-4 10.8-6.4a1.2 1.2 0 0 0 0-1.2C21.3 9 17.5 5 12 5Zm0 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm0-6a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z"/></svg></template>
          </button>
          </div>
        </div>

          <button type="submit" class="lg-botao" :disabled="carregando">{{ carregando ? 'Cadastrando...' : 'Cadastrar' }}</button>

          <p class="lg-troca">
            Já tem conta?
            <a href="#" @click.prevent="trocarModo('login')">Fazer login</a>
          </p>
        </form>
      </div>
    </main>
  </div>
</template>

<style scoped>
/* Cores tiradas do logotipo: azul-marinho e verde-azulado */
.lg-pagina {
  --marinho: #061840;
  --marinho-2: #0a2a5c;
  --turquesa: #0c8381;
  --turquesa-claro: #14a5a1;
  --fundo: #f3f6fa;
  --texto: #1b2433;
  --suave: #5b6678;
  --borda: #d7dee8;
  display: grid;
  grid-template-columns: minmax(340px, 5fr) 6fr;
  min-height: 100vh;
  font-family: inherit;
  color: var(--texto);
}

/* ---------- lado da marca ---------- */
.lg-marca {
  position: relative;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 3rem 3rem 2rem;
  color: #fff;
  background:
    radial-gradient(circle at 15% 12%, rgba(20, 165, 161, 0.35), transparent 45%),
    linear-gradient(155deg, var(--marinho) 0%, var(--marinho-2) 55%, #0b5e72 120%);
}

/* quadradinhos "pixelados", como no logotipo */
.lg-marca::before,
.lg-marca::after {
  content: '';
  position: absolute;
  pointer-events: none;
}
.lg-marca::before {
  width: 360px;
  height: 360px;
  right: -140px;
  bottom: -140px;
  border: 46px solid rgba(255, 255, 255, 0.05);
  border-radius: 50%;
}
.lg-marca::after {
  width: 120px;
  height: 120px;
  top: 40px;
  right: 40px;
  background-image: radial-gradient(rgba(255, 255, 255, 0.28) 2px, transparent 2.5px);
  background-size: 20px 20px;
}

.lg-marca-conteudo {
  position: relative;
  z-index: 1;
  margin: auto 0;
  text-align: center;
}

.lg-logo {
  width: 190px;
  height: 190px;
  margin: 0 auto 1.4rem;
  border-radius: 50%;
  background: #fafafa;
  display: grid;
  place-items: center;
  box-shadow: 0 0 0 8px rgba(255, 255, 255, 0.12), 0 16px 40px rgba(0, 0, 0, 0.35);
  overflow: hidden;
}
.lg-logo img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  transform: scale(1.15); /* aproxima o desenho, que tem margem branca em volta */
}

.lg-marca h1 {
  margin: 0;
  font-size: 2.4rem;
  font-weight: 800;
  letter-spacing: 0.01em;
}
.lg-sub {
  margin: 0.3rem 0 1.1rem;
  font-size: 1rem;
  color: rgba(255, 255, 255, 0.8);
}
.lg-selo {
  display: inline-block;
  padding: 0.35rem 1rem;
  border-radius: 999px;
  font-size: 0.8rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  background: rgba(20, 165, 161, 0.28);
  border: 1px solid rgba(255, 255, 255, 0.35);
}

.lg-recursos {
  list-style: none;
  padding: 0;
  margin: 2.2rem auto 0;
  max-width: 340px;
  text-align: left;
}
.lg-recursos li {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  margin-bottom: 0.8rem;
  font-size: 0.95rem;
  color: rgba(255, 255, 255, 0.9);
}
.lg-recursos svg {
  flex-shrink: 0;
  width: 24px;
  height: 24px;
  padding: 4px;
  border-radius: 50%;
  fill: #fff;
  background: var(--turquesa);
}

.lg-rodape {
  position: relative;
  z-index: 1;
  margin: 0;
  text-align: center;
  font-size: 0.8rem;
  color: rgba(255, 255, 255, 0.6);
}

/* ---------- lado do formulário ---------- */
.lg-painel {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1.25rem;
  background: var(--fundo);
}

.lg-cartao {
  width: 100%;
  max-width: 430px;
  padding: 2.4rem 2.2rem 2rem;
  background: #fff;
  border-radius: 18px;
  border-top: 5px solid var(--turquesa);
  box-shadow: 0 18px 50px rgba(6, 24, 64, 0.12);
}

.lg-cartao-marca {
  display: none; /* só aparece no celular */
}

.lg-cartao h2 {
  margin: 0 0 0.3rem;
  font-size: 1.7rem;
  font-weight: 800;
  color: var(--marinho);
}
.lg-intro {
  margin: 0 0 1.5rem;
  color: var(--suave);
  font-size: 0.95rem;
}

.lg-campo {
  margin-bottom: 1.05rem;
}
.lg-campo label {
  display: block;
  margin-bottom: 0.35rem;
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--marinho);
}
.lg-entrada {
  position: relative;
}
.lg-ico {
  position: absolute;
  left: 0.9rem;
  top: 50%;
  width: 19px;
  height: 19px;
  transform: translateY(-50%);
  fill: #8a96a8;
  pointer-events: none;
}
.lg-input {
  width: 100%;
  height: 48px;
  padding: 0 2.9rem 0 2.8rem;
  font-size: 0.97rem;
  color: var(--texto);
  background: #f8fafc;
  border: 1.5px solid var(--borda);
  border-radius: 10px;
  outline: none;
  transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
}
.lg-input:focus {
  background: #fff;
  border-color: var(--turquesa);
  box-shadow: 0 0 0 4px rgba(12, 131, 129, 0.16);
}
.lg-entrada:focus-within .lg-ico {
  fill: var(--turquesa);
}

.lg-olho {
  position: absolute;
  right: 0.35rem;
  top: 50%;
  width: 38px;
  height: 38px;
  transform: translateY(-50%);
  display: grid;
  place-items: center;
  border: none;
  background: transparent;
  border-radius: 8px;
  cursor: pointer;
}
.lg-olho svg {
  width: 20px;
  height: 20px;
  fill: #8a96a8;
}
.lg-olho:hover svg {
  fill: var(--turquesa);
}

.lg-botao {
  width: 100%;
  height: 50px;
  margin-top: 0.5rem;
  font-size: 1rem;
  font-weight: 700;
  color: #fff;
  border: none;
  border-radius: 10px;
  cursor: pointer;
  background: linear-gradient(100deg, var(--marinho-2), var(--turquesa));
  box-shadow: 0 8px 20px rgba(12, 131, 129, 0.3);
  transition: transform 0.1s, box-shadow 0.15s, filter 0.15s;
}
.lg-botao:hover:not(:disabled) {
  filter: brightness(1.08);
  box-shadow: 0 10px 24px rgba(12, 131, 129, 0.38);
}
.lg-botao:active:not(:disabled) {
  transform: translateY(1px);
}
.lg-botao:disabled {
  opacity: 0.65;
  cursor: wait;
}

.lg-troca {
  margin: 1.4rem 0 0;
  text-align: center;
  font-size: 0.92rem;
  color: var(--suave);
}
.lg-troca a {
  font-weight: 700;
  color: var(--turquesa);
  text-decoration: none;
}
.lg-troca a:hover {
  text-decoration: underline;
}

.lg-aviso {
  margin-bottom: 1.1rem;
  padding: 0.7rem 0.9rem;
  font-size: 0.88rem;
  border-radius: 10px;
  border: 1px solid transparent;
}
.lg-aviso.ok {
  color: #1d6b3a;
  background: #e6f6ec;
  border-color: #b9e2c7;
}
.lg-aviso.erro {
  color: #a61e1e;
  background: #fdeaea;
  border-color: #f3c1c1;
}

/* ---------- celular / tablet ---------- */
@media (max-width: 860px) {
  .lg-pagina {
    grid-template-columns: 1fr;
  }
  .lg-marca {
    display: none;
  }
  .lg-painel {
    align-items: flex-start;
    min-height: 100vh;
    padding: 0;
    background: linear-gradient(180deg, var(--marinho) 0, var(--marinho-2) 190px, var(--fundo) 190px);
  }
  .lg-cartao {
    max-width: none;
    margin: 1.2rem 1rem;
    padding: 1.6rem 1.3rem 1.5rem;
  }
  .lg-cartao-marca {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    margin-bottom: 1.3rem;
    padding-bottom: 1.1rem;
    border-bottom: 1px solid var(--borda);
  }
  .lg-cartao-marca img {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    object-fit: cover;
    background: #fafafa;
  }
  .lg-cartao-marca strong {
    display: block;
    font-size: 1.15rem;
    color: var(--marinho);
  }
  .lg-cartao-marca small {
    color: var(--suave);
    font-size: 0.78rem;
  }
}
</style>
