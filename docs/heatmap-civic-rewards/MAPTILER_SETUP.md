# MapTiler setup
The default /incident-map page supports the regional table and charts without a key.
For map tiles, add these settings to the local, untracked .env file.

```dotenv
MAPTILER_ENABLED=true
MAPTILER_STYLE=streets-v2
VITE_MAPTILER_PUBLIC_KEY=replace_with_a_website_restricted_public_key
```

The browser sees this key. Restrict it to the permitted site origins, including the development host and port if needed. Keep private credentials separate. Clear Laravel's config cache after editing. The tile provider receives tile requests from the browser.
