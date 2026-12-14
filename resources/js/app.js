import { createInertiaApp, router } from '@inertiajs/vue3'
import { createApp, h } from 'vue'
import '../css/portal-responsive.css'

// Vue pages rendered by Inertia.
const pages = {
  ...import.meta.glob('./Pages/Portal/Login.vue'),
  ...import.meta.glob('./Pages/Portal/Signup.vue'),
  ...import.meta.glob('./Pages/Portal/Categories.vue'),
  ...import.meta.glob('./Pages/Portal/NewsEntry.vue'),
  ...import.meta.glob('./Pages/Portal/DashboardHost.vue'),
  ...import.meta.glob('./Pages/Portal/Dashboard.vue'),
  ...import.meta.glob('./Pages/Portal/NewsManagement.vue'),
  ...import.meta.glob('./Pages/Portal/NewsRequests.vue'),
  ...import.meta.glob('./Pages/Portal/NewsEdit.vue'),
  ...import.meta.glob('./Pages/Portal/Reporters.vue'),
  ...import.meta.glob('./Pages/Portal/UserManagement.vue'),
  ...import.meta.glob('./Pages/Portal/SiteSettings.vue'),
  ...import.meta.glob('./Pages/Portal/Profile.vue'),
  ...import.meta.glob('./Pages/Portal/AdManagement.vue'),
  ...import.meta.glob('./Pages/Admin/Login.vue'),
  ...import.meta.glob('./Pages/Admin/Dashboard.vue'),
  ...import.meta.glob('./Pages/Admin/Portals/Index.vue'),
  ...import.meta.glob('./Pages/Admin/Portals/Show.vue'),
  ...import.meta.glob('./Pages/Admin/Requests/Index.vue'),
  ...import.meta.glob('./Pages/Admin/Activity/Index.vue'),
  ...import.meta.glob('./Pages/Admin/Packages/Index.vue'),
  ...import.meta.glob('./Pages/Admin/Admins/Index.vue'),
}

const inertiaPage = document.querySelector('script[data-page][type="application/json"]')
const inertiaRootId = inertiaPage?.nextElementSibling?.id || 'app'

if (inertiaPage) createInertiaApp({
  id: inertiaRootId,
  resolve: (name) => {
    const page = pages[`./Pages/${name}.vue`]

    if (!page) {
      throw new Error(`Inertia page not found: ${name}`)
    }

    return page()
  },
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el)
  },
})

// Keep the Phoenix shell mounted when a plain internal link is used inside either
// panel. Inertia <Link> components already prevent the native click themselves.
document.addEventListener('click', (event) => {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return

  const link = event.target.closest('a[href]')
  if (!link || link.target && link.target !== '_self' || link.hasAttribute('download')) return

  const url = new URL(link.href, window.location.href)
  if (url.origin !== window.location.origin || url.hash && url.pathname === window.location.pathname) return

  const isAdminPage = /^\/admin(?:\/|$)/.test(url.pathname)
  const isPortalPage = url.pathname === '/' || /^\/(?:dashboard|categories|news|news-requests|reporters|user-management|site-settings|ads|profile)(?:\/|$)/.test(url.pathname)
  if (!isAdminPage && !isPortalPage) return

  event.preventDefault()
  router.visit(url.href)
})

// Portal navigation is rendered by the Blade shell, so update its active state
// after an Inertia visit without rebuilding the shell or its icons.
function updatePortalModuleShell(path) {
  if (!document.getElementById('portal-inertia')) return
  const isModule = path === '/' || path === '/dashboard' || /^\/(?:categories|news|news-requests|reporters|user-management|site-settings|ads|profile)(?:\/|$)/.test(path)
  document.documentElement.classList.toggle('portal-module-page', isModule)
}

updatePortalModuleShell(window.location.pathname)

router.on('navigate', (event) => {
  const path = new URL(event.detail.page.url, window.location.origin).pathname
  updatePortalModuleShell(path)

  const nav = document.getElementById('navbarVerticalNav')
  if (!nav || !document.getElementById('portal-inertia')) return

  const categoryActive = path.startsWith('/categories')
  const siteSettingsActive = path.startsWith('/site-settings')
  const adManagementActive = path.startsWith('/ads')
  const reportersActive = path.startsWith('/reporters')
  const userManagementActive = path.startsWith('/user-management')
  const newsRequestActive = path.startsWith('/news-requests')
  const newsModuleActive = path.startsWith('/news') || newsRequestActive

  nav.querySelectorAll('a.nav-link').forEach((link) => {
    const url = new URL(link.href, window.location.origin)
    if (url.origin !== window.location.origin || url.hash) return

    const target = url.pathname
    const active = target === '/' || target === '/dashboard'
      ? path === '/' || path === '/dashboard' || path === '/dashboard/project-management'
      : target.startsWith('/user-management/')
        ? path === target
      : target === '/categories'
        ? categoryActive
        : target === '/site-settings'
          ? siteSettingsActive
          : target === '/ads'
            ? adManagementActive
        : target === '/reporters'
          ? reportersActive
        : target === '/news/create'
          ? path === '/news/create'
          : target === '/news'
            ? path === '/news' || /^\/news\/\d+(?:\/edit)?$/.test(path)
            : target === '/news-requests'
              ? newsRequestActive
            : false
    link.classList.toggle('active', active)
  })

  const userLink = nav.querySelector('a[href="#portal-user-management"]')
  const userMenu = nav.querySelector('#portal-user-management')
  if (userLink) {
    userLink.classList.toggle('active', userManagementActive)
    userLink.setAttribute('aria-expanded', String(userManagementActive))
  }
  userMenu?.classList.toggle('show', userManagementActive)

  const basicLink = nav.querySelector('a[href="#portal-basic-setup"]')
  const categoryMenu = nav.querySelector('#portal-basic-setup')
  if (basicLink) {
    basicLink.classList.toggle('active', categoryActive || siteSettingsActive)
    basicLink.setAttribute('aria-expanded', String(categoryActive || siteSettingsActive))
  }
  categoryMenu?.classList.toggle('show', categoryActive || siteSettingsActive)

  const newsLink = nav.querySelector('a[href="#portal-news"]')
  const newsMenu = nav.querySelector('#portal-news')
  if (newsLink) {
    newsLink.classList.toggle('active', newsModuleActive)
    newsLink.setAttribute('aria-expanded', String(newsModuleActive))
  }
  newsMenu?.classList.toggle('show', newsModuleActive)
})
