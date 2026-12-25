# Security Policy

## Supported versions

| Version | Supported |
| --- | --- |
| 2.x | Yes |
| 1.x | No |

## Reporting a vulnerability

Please email hello@usamamuneer.me rather than opening a public issue. You should
get an acknowledgement within 72 hours and an assessment within a week.

Include the affected version, a description of the impact, and steps to
reproduce.

## Notes for auditors

These areas are worth the closest look:

- **Click redirects.** Tracked links never contain the destination. The click
  route looks the ad up by key and hash, and only redirects to `http` or
  `https` URLs set in the admin. Anything else goes to `routes.fallback_redirect`.
- **Public endpoints.** The impression beacon and the lazy-render endpoint run
  without session or CSRF middleware so they work on cached pages. Abuse is
  limited by bot filtering and per-IP, per-ad rate limits, and render responses
  are `private, no-store`.
- **AdSense snippets.** The Auto Ads snippet entered in the admin is printed
  into every page, so it is checked by `ValidAdsenseAutoSnippet` before saving
  and again before it is printed.
- **Admin output.** Ad names and alt text are escaped. Only the validated Auto
  Ads snippet is printed unescaped.
