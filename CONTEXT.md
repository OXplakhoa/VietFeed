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
