// Read-only export of VietFeed articles whose source AND category are active
// (same filter as VietFeed's SearchController). One JSON object per line.
const srcs = {}; db.sources.find({is_active: true}, {name: 1, slug: 1}).forEach(s => srcs[String(s._id)] = s.slug || s.name);
const cats = {}; db.categories.find({is_active: true}, {name: 1, slug: 1}).forEach(c => cats[String(c._id)] = c.slug || c.name);
const total = db.articles.countDocuments();
let n = 0;
db.articles.find({source_id: {$in: Object.keys(srcs)}, category_id: {$in: Object.keys(cats)}},
                 {original_url: 1, source_id: 1, category_id: 1, title: 1, description: 1, published_at: 1, created_at: 1})
  .forEach(a => {
    n++;
    print(JSON.stringify({
      doc_id: String(a._id), title: a.title ?? null, url: a.original_url ?? null,
      topic: cats[a.category_id], source: srcs[a.source_id],
      published_at: a.published_at instanceof Date ? a.published_at.toISOString() : (a.published_at ?? null),
      created_at: a.created_at instanceof Date ? a.created_at.toISOString() : (a.created_at ?? null),
      body: a.description ?? null }));
  });
print(JSON.stringify({_export_meta: {total_articles: total, exported_active: n, active_sources: Object.keys(srcs).length, active_categories: Object.keys(cats).length}}));
