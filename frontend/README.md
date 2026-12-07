# Hearthwrite frontend (Vite + React)

Catalogued UI kit and homepage island. WordPress stays the CMS. See [`docs/frontend-architecture.md`](../docs/frontend-architecture.md) and [`docs/frontend-catalog.md`](../docs/frontend-catalog.md).

```bash
cd frontend
npm install
npm run storybook    # catalog UI
npm run dev          # mock homepage
npm run build        # hashed assets → wp-content/themes/kadence-child/app/
```

Islands (home, collections, explore, communities, feed, messages, notifications, library) are permanent. `?hw_ui=php` does not switch them back to PHP.
