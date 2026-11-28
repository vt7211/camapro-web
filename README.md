# camapro-web.local

Document root: `public_html/` — React SPA (sau build) + PHP API proxy.

| Thành phần | Đường dẫn |
|------------|-----------|
| Frontend build | `public_html/` (`index.html`, `assets/`) |
| API proxy | `public_html/api/` |
| Config + lib PHP | `private/camapro-api-config.php`, `private/camapro-api-lib/` |

## Deploy frontend mới

```bash
cd frontend
npm run deploy:local-web
```

Hoặc tách bước: `npm run build:local-web` rồi `bash scripts/deploy-local-web.sh`.

## Luồng request

```
https://camapro-web.local/          → index.html (React)
https://camapro-web.local/tin-tuc    → index.html (SPA routing)
https://camapro-web.local/api/home   → PHP proxy → camapro.local/api/home
```

## Dev với Vite (hot reload)

```bash
cd frontend && npm run dev
```

Vite proxy `/api` → `https://camapro-web.local` (cùng PHP proxy như trên).
