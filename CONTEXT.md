# VietFeed

VietFeed is a news reader that gathers articles from trusted publishers' RSS feeds, groups them into categories and Stories, and links readers back to the original publisher.

## Language

**Ấn bản** (Edition):
The set of publishers a reader is currently browsing: *Việt Nam* (Vietnamese publishers) or *Quốc tế* (international publishers). Việt Nam is the default. The switch shows just these two names.
_Avoid_: Global, Ấn bản Việt, language, region, mode, tab

**Tin mới nhất**:
The page that lists every article of the current Ấn bản, newest first, with endless scrolling. It lives at `/moi-nhat`.
_Avoid_: feed, timeline, all news

**Trang chủ** (Landing):
The front page: a fixed, curated selection of articles that ends in a footer. It never scrolls endlessly.
_Avoid_: homepage feed

**Lịch sử đọc** (Reading history):
The record of which articles a signed-in reader opened and when. The reader can switch it off and erase it at any time.
_Avoid_: tracking, views, analytics

**Gu đọc** (Reading profile):
A reader's own summary of how they read: their totals and the categories they engage with most, shown only to that reader on their profile.
_Avoid_: stats, insights, dashboard

**Học** (Study):
The place at `/hoc` to read Japanese and English news and look up words as you read. Reading and lookup are open to everyone; keeping words and clippings needs a free account.
_Avoid_: course, lesson page, Pro study mode

**Sạp báo** (Newsstand):
The front pages on Học, one per publisher, made from articles VietFeed already has. Enabled papers open on Trang đọc inside VietFeed; papers without stored text link out to the publisher's site.
_Avoid_: reader, card grid, carousel

**Trang đọc** (Reader):
The opened newspaper sheet at `/hoc/doc/{article}` where a reader reads a newsstand article inside VietFeed, looks up words with Tra từ, and cuts sentences into Sổ cắt báo, with credit and a link to the original. Open to everyone; serves only newsstand papers enabled in config.
_Avoid_: lens, iframe, proxy, article detail

**Sổ cắt báo** (Clippings):
The sentences one reader has cut from articles, each with its highlights and a link back to the article.
_Avoid_: bookmarks, notes, saved articles
