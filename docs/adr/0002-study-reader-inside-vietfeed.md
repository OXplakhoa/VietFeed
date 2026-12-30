# Học opens enabled newsstand articles inside VietFeed

## Decision

Picking an enabled paper on Sạp báo (`/hoc`) opens the article inside VietFeed at `/hoc/doc/{article}` (Trang đọc) with the full text, publisher credit, a link to the original article, the `Tra từ` word lookup pen, and in-place clipping into Sổ cắt báo. The floating lens (Kính VietFeed), the publisher popup window, and the hidden iframe are removed.

Reading and word lookup are open to everyone; saving words and clippings requires a verified free account.

Only active Japanese (`nhat_ban`) and English (`quoc_te`) sources that are both on `config('study.newsstand')` and explicitly listed in `config('study.reader_publishers')` are served by Trang đọc: currently **The Guardian**, **BBC**, **Jiji**, and **Global Voices**. Vietnamese editions and any other source return `404`, so Trang đọc cannot be used to bypass the Reading Pass.

**NHK**, **Asahi**, and **The New York Times** have no server-side text. Their articles link out to the publisher, are listed only while at most 5 days old (`Newsstand::LINK_OUT_DAYS`), and readers can bring one into their own private account via "Gửi về VietFeed" or "Dán bài".

**Global Voices** is added in English (`globalvoices.org/feed/`) and Japanese (`jp.globalvoices.org/feed/`). Full text is extracted from RSS `content:encoded` on ingest (`config('reading_time.feed_text')`) under **CC BY 3.0**: author (and translator for Japanese) and the original link are shown at the top, the licence is linked, a notice states that the text was changed, photos are stripped because the text licence does not cover them, and articles republished from partner outlets are skipped.

## Why

Kính VietFeed relied on Document Picture-in-Picture, a scripted publisher popup, and a hidden iframe. It degraded poorly on phones and browsers without Document PiP, and forced readers to drag or paste words across two windows. Reading in place with the existing `Tra từ` pen and Sổ cắt báo works on desktop and mobile with one page and no popup hacks.

## What was considered

- **Keep Kính VietFeed and link every article out**: avoids serving full text, but leaves mobile and non-Chromium readers with a broken workflow and keeps the hidden-iframe workaround.
- **Serve only CC-licensed sources (Global Voices alone)**: avoids republishing-term risk entirely, and Global Voices is included on those terms, but leaves Học without major mainstream Japanese and English dailies.
- **Expose all stored `ArticleText` records in the reader**: would serve Vietnamese papers already fetched for `reading_minutes` and open a way around the Reading Pass. Rejected; `Newsstand::readablePaperFor()` restricts `/hoc/doc/{article}` to enabled newsstand papers.

## Consequences

- **Unverified terms (accepted risk)**: The republishing terms of **The Guardian**, **BBC**, and **Jiji** have **not** been verified for full-text display. This departs from [ADR 0001](0001-global-sources-public-rss-only.md) for the Học reader. The owner accepts this risk for a non-commercial portfolio project, with visible credit and a link to the original on every sheet.
- **One-line kill switch**: Removing a publisher's line from `study.reader_publishers` in `config/study.php` immediately switches it off—`/hoc/doc/{article}` returns `404` and Sạp báo falls back to linking out (up to 5 days old) without code changes or deleting stored records.
- **Attribution metadata on `ArticleText`**: `article_texts` carries `author`, `translator`, `license`, `license_url`, and `changed` so CC BY 3.0 requirements are preserved from ingest to display.
- **Simpler frontend**: Drops Document PiP, popup window management, and the hidden iframe.
