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
The page at `/hoc` for learning Japanese and English from real news. It is open to everyone; keeping words and clippings needs a free account.
_Avoid_: course, lesson page, Pro study mode

**Sạp báo** (Newsstand):
The front pages on Học, one per publisher, made from articles VietFeed already has. Articles open on the publisher's own site.
_Avoid_: reader, embedded article

**Kính VietFeed** (Lens):
The small window that stays above the publisher's site. A word dropped into it shows its reading and meaning; a sentence becomes a clipping. Browsers without a floating window show it inside Học.
_Avoid_: widget, popup, extension

**Sổ cắt báo** (Clippings):
The sentences one reader has cut from articles, each with its highlights and a link back to the article.
_Avoid_: bookmarks, notes, saved articles
