# MapTiler API Configuration & Privacy Guide

Truth Uncovered integrates MapTiler raster/vector map tiles purely for displaying the **Bangladesh administrative map canvas** behind anonymized `PublicCaseSummary` clusters on `/incident-map`.

## 1. Environment Variables
Add your MapTiler key only inside your untracked local `.env` file (never commit `.env` to Git):

```dotenv
MAPTILER_ENABLED=true
MAPTILER_API_KEY=your_real_maptiler_key_here
MAPTILER_STYLE=streets-v2
VITE_MAPTILER_PUBLIC_KEY=your_real_maptiler_key_here
```

- When `MAPTILER_ENABLED=false` or `MAPTILER_API_KEY` is blank:
  - No API key is rendered into Blade attributes or JSON endpoints (`maptiler.tile_url` returns `null`).
  - `/incident-map` displays a clear status banner and falls back seamlessly to the accessible regional breakdown table and bar chart so all analytics remain usable without an external key.
- Domain restriction recommended in the MapTiler Cloud dashboard: restrict your public key to your development/production origins (e.g., `http://127.0.0.1:1794/*`).

## 2. Config Reference (`config/maptiler.php`)
- `enabled`: boolean (`MAPTILER_ENABLED`)
- `api_key`: string (`MAPTILER_API_KEY`)
- `style`: MapTiler style slug (`streets-v2`, `pastel`, `backdrop`, etc.)
- `tile_size`: `512` (`@2x` crisp rendering on HiDPI displays)
- `attribution`: `&copy; MapTiler &copy; OpenStreetMap contributors`
- `default_center` / `default_zoom`: Bangladesh center `[23.685, 90.3563]`, zoom `7`.
