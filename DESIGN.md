# VietFeed design rules

The owner approved these rules on 2026-12-06. Every UI change, design brief and prototype
follows them. Terms are defined in `CONTEXT.md`.

## Concept
A modern morning paper (Monocle, FT Weekend) with calm, Anthropic-like motion. It must not
look like a typical Vietnamese news portal.

## Copy
- **Speak to readers, never about the system.** User-facing pages and emails never show
  infrastructure or internal numbers. That means no counts of fetched articles, feeds or
  sources ("491 bài trong 24 giờ · 26 nguồn RSS"), no "tổng hợp từ RSS", no "không lưu trữ
  toàn văn" and no explanations of how a feature works inside. It also means no demo,
  sandbox or Stripe test-mode notices, no test card numbers, and no "dữ liệu có thể bị
  reset". Crediting the publisher is fine ("Đọc toàn bài trên VnExpress", "Ảnh: Tuổi Trẻ").
  *Why: the owner said such text looks amateurish and careless; the product is for readers,
  not developers.*
- **Write as an outside reader would understand it.** Assume the reader knows nothing about
  technology. Avoid jargon such as RSS, feed, quota, AI pipeline, cache, sync and "cổng
  Stripe". Say what the reader gets ("Đọc không giới hạn", "Xem các báo đưa tin thế nào"),
  not how it is built. *Why: owner, "không phải ai cũng có kiến thức về công nghệ".*
- **Show what is good, hide what is weak.** Use the reader's own language and lead with
  benefits (calm reading, many publishers side by side, stories that follow an event).
  Never surface plumbing or limitations that make the product look small or unfinished
  (RSS, source counts, "chỉ có tóm tắt", "đang thử nghiệm"). If a limit must be stated,
  say it once, plainly and positively, where the reader needs it. *Why: owner, "cái gì tốt
  nên khoe, cái gì xấu nên che".*
- No demo or test banners on any public page. *Check: grep Blade for `demo-banner` and
  `test mode` in CI.*
- The edition labels are exactly "Việt Nam" and "Quốc tế" (as headings: "Ấn bản Việt Nam" and
  "Ấn bản Quốc tế"). Never use "Việt" or "Global". *Why: owner, "nghe nó hay hơn".*

## Layout
- Trang chủ is a complete edition: at least 6 sections, no two consecutive sections with the
  same layout, ending in a "Tin mới nhất" link and the footer. *Why: owner, "depth" means a
  full paper with varied rhythm, not a teaser.*
- Trang chủ never scrolls endlessly. Endless scrolling lives only at `/moi-nhat`.
- Don't use dense grids of equal cards, a second accent colour, or a coloured category label
  on every card. VietFeed red `#D62839` is one accent per screen region. *Why (inferred,
  approved): that is what makes portals feel cluttered.*
- Trang đọc (`/hoc/doc/{article}`) is an opened newspaper sheet: warm paper colour (distinct
  from the page background), the paper's plate and credit with a link to the original at the
  top, headline in Playfair Display (`Noto Serif JP` for Japanese), body in Faustina (`Noto
  Sans JP` for Japanese), and the reader's torn-paper clippings from Sổ cắt báo beside the
  sheet on wide screens.

## Typography
- Use only Playfair Display and Be Vietnam Pro, plus Faustina for the text of an article and
  nothing else. Playfair is for display text and headlines
  at 20px and up; anything smaller is Be Vietnam Pro. One exception, chosen by the owner on
  2026-12-24: toasts are newspaper clippings set in bold Playfair at 16–17px. *Why: owner found mixed or small fonts
  "thô"; Playfair hairlines plus Vietnamese diacritics look rough when small.* *Check:
  stylelint `font-family` allowlist; Figtree is banned.*
- Japanese text uses Noto Serif JP for display and Noto Sans JP for reading, and always carries `lang="ja"`. On Học each
  front page is set the way that paper sets its own (vertical columns, its real name, never its logo).

## Interaction
- The collapsed navbar shows only search (left), the VietFeed wordmark (centre) and the
  account (right). It never shows the category row, not even when scrolling up. *Why: owner,
  "like anthropic.com, not sub-categories".*
- Reading time comes only from `reading_minutes` (the word count of the original article) and
  shows as "X phút đọc". The reading-progress bar exists only on the article page, is
  transform-based, and fills completely at the end of the article text.
- The USD/SJC ticker always uses the sparkline sweep (2.5s linear) and the pulsing dot, at
  every breakpoint including 390px. The heartbeat is used nowhere else.
- A control answers for itself. A toast is only for what the page cannot show: the result of a
  form after a reload, a failure, or a step the reader must take. *Why: owner, saving an
  article needs a good button, not a message about it.*

## Motion and production
- Verify every UI change at 390px and 1440px. iPhone Safari is a primary target.
- Each page has one authored motion moment; on Trang chủ it is the masthead hand-off.
  On Học it is the front pages: an opened hand on a wide screen, a pile to throw through on a phone. *Why: owner chose
  it on 2026-12-26 over a drawn newsstand, which looked like a game.* On Trang đọc it is the
  opened sheet rising into place when opened (opacity only under reduced motion).
- Timing:
  - small feedback 150–200ms
  - state changes 200–300ms
  - page changes 300–400ms
- Use one ease everywhere: `cubic-bezier(0.16,1,0.3,1)`.
- Don't animate keyboard-triggered actions. The reduced-motion path keeps opacity and drops
  movement. *Check: stylelint bans `transition: all`.*
- Show article images with `<x-news-image>`: it asks the publisher's own image server for a copy that fits the slot
  (`srcset`, `sizes`). Signed addresses (VnExpress, Dân trí, the Guardian) cannot be resized and stay as they are.

## The mark

- The mark is a V standing on the red dot of "Việt" (the dấu nặng). `public/favicon.svg` is the drawing;
  the `.ico` and the PNG files in `public/icons/` are the same mark at fixed sizes.
- The V never changes. A season may change the dot and the ground only (Tết: an apricot flower on seal
  red, `favicon-tet.svg`), and only in the browser tab. Installed apps keep the year-round mark,
  because phones rarely refresh their icons.
- The nameplate stays the word VietFeed. Do not set the mark beside it in the masthead.

## Seasons
The owner approved the Tết issue on 2027-01-01. A super admin turns it on under "Giao diện mùa"; `?season=tet` shows it
to that admin only.
- A season is a special printed issue of the same paper, not stickers on top of it. Trang chủ is the cover: lattice frame,
  couplets, goat seal, apricot branch. Every other page only takes the colours and the paper, and long text is read on
  plain paper. *Why: reading comes first.*
- Articles and the study reader get a quiet version: an apricot branch in each side margin, whose buds open as the reader
  gets further, and the goat seal at the foot of the text. Nothing is drawn behind the words.
- Sad news keeps the normal look: "Không trang trí theo mùa ở bài này" when editing the article in admin.
- Two inks beside the black: red is the drawing plate, ochre the flat colour plate, printed slightly out of register.
  While Tết is on they replace VietFeed red. Hoa mai stays bright yellow in the dark too.
- Petals gather on the lines of the page while the reader rests, and a scroll sweeps them to both sides. They never lie on
  words. Reduced motion shows the same picture, still.
- The goat seal gives one word a day ("xin chữ"): red paper, a brush, the seal pressed last.
- A season may not slow the page: its files load only while it is on, the canvas sleeps when nothing moves, and the switch
  between light and dark changes one attribute, with no page-wide fade.
