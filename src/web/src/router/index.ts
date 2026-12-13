import { createRouter, createWebHistory } from 'vue-router';
import StatusPage from '../features/status/pages/StatusPage.vue';

import CollectionsPage from '../features/library/pages/CollectionsPage.vue';

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', redirect: { name: 'collections' } },
    { path: '/system/status', name: 'status', component: StatusPage },
    {
      path: '/system/comfy-files',
      name: 'comfy-files',
      component: () => import('../features/status/pages/ComfyFilesPage.vue'),
    },
    { path: '/library/collections', name: 'collections', component: CollectionsPage },
    { path: '/jobs', name: 'jobs', component: () => import('../features/jobs/pages/JobsPage.vue') },
    {
      path: '/collections/:collection/import',
      name: 'import',
      component: () => import('../features/library/pages/ImportPage.vue'),
      props: true,
    },
    {
      path: '/collections/:collection/images',
      name: 'gallery',
      component: () => import('../features/library/pages/GalleryPage.vue'),
      props: true,
    },
    {
      path: '/collections/:collection/images/:asset/people',
      name: 'person-review',
      component: () => import('../features/library/pages/PersonReviewPage.vue'),
      props: true,
    },
    {
      path: '/collections/:collection/images/:asset',
      name: 'viewer',
      component: () => import('../features/library/pages/ViewerPage.vue'),
      props: true,
    },
    {
      path: '/collections/:collection/drafts',
      name: 'drafts',
      component: () => import('../features/library/pages/DraftsPage.vue'),
      props: true,
    },
    {
      path: '/collections/:collection/exports',
      name: 'exports',
      component: () => import('../features/library/pages/ExportsPage.vue'),
      props: true,
    },
    {
      path: '/collections/:collection/lm-studio',
      name: 'lmstudio',
      component: () => import('../features/integrations/pages/LmStudioPage.vue'),
      props: true,
    },
    {
      path: '/help',
      name: 'help',
      component: () => import('../features/status/pages/HelpPage.vue'),
    },
  ],
});
