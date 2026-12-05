import { createRouter, createWebHistory } from 'vue-router'
import { useSession } from './stores/session'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', name: 'login', component: () => import('./views/LoginView.vue') },
    { path: '/', component: () => import('./layouts/DeskLayout.vue'), children: [
      { path: '', name: 'dashboard', component: () => import('./views/DashboardView.vue') },
      { path: 'tickets', name: 'tickets', component: () => import('./views/TicketListView.vue') },
      { path: 'tickets/nuevo', name: 'new-ticket', component: () => import('./views/NewTicketView.vue') },
      { path: 'tickets/:id', name: 'ticket', component: () => import('./views/TicketView.vue') },
      { path: 'notificaciones', name: 'inbox', component: () => import('./views/InboxView.vue') },
      { path: 'administracion/:catalog(users|departments|memberships|categories)?', name: 'admin', component: () => import('./views/AdminView.vue') },
      { path: ':pathMatch(.*)*', name: 'missing', component: () => import('./views/MissingView.vue') },
    ] },
  ],
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach(async to => {
  const session = useSession()
  if (!session.checked) {
    await session.restore().catch(() => undefined)
  }
  if (to.name === 'login') return session.user ? { name: 'dashboard' } : true
  if (!session.user) return { name: 'login', query: { redirect: to.fullPath } }
  if (to.name === 'admin' && !session.admin) return { name: 'dashboard' }
  if (to.name === 'new-ticket' && !session.user.department) return { name: 'tickets' }
  return true
})
