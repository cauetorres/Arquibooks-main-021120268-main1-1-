import { createRouter, createWebHistory } from 'vue-router'

import Login from '../views/login.vue'
import { getToken } from '../api'
 
const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'login',
      component: Login,
    },
    {
      path: '/pessoas',
      name: 'pessoas',
      component: () => import('../views/pessoas.vue'),
    },
    {
      path: '/dashboard',
      name: 'dashboard',
      component: () => import('../views/dashboard.vue'),
    },
    {
      path: '/livros',
      name: 'livros',
      component: () => import('../views/livros.vue'),
    },
    {
      path: '/devolucoes',
      name: 'devolucoes',
      component: () => import('../views/devolucoes.vue'),
    },
     {
      path: '/emprestimos',
      name: 'emprestimos',
      component: () => import('../views/emprestimos.vue'),
    },
    {
      path: '/ocorrencias',
      redirect: { path: '/devolucoes', query: { aba: 'ocorrencias' } },
    },
    {
      path: '/backup',
      name: 'backup',
      component: () => import('../views/backup.vue'),
    },
    {
      path: '/email',
      name: 'email',
      component: () => import('../views/email.vue'),
    },
  ],
})

// Só entra nas telas quem fez login
router.beforeEach((to) => {
  const logado = !!getToken()
  if (to.name !== 'login' && !logado) return { name: 'login' }
  if (to.name === 'login' && logado) return { name: 'dashboard' }
})
 
export default router
