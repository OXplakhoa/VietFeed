// VietFeed — MongoDB queries for the NoSQL report (docs/report/access-patterns.md).
// Run on the LOCAL dev database only, never production:
//   scripts/nosql/run-queries.sh mongo
// In Compass, paste one block at a time (the sample ids are looked up first).

db = db.getSiblingDB('vietfeed');
const show = (code, value) => { print(`\n=== ${code}`); printjson(value); };

const sample = db.articles.findOne({ slug: { $exists: true }, category_id: { $exists: true } }, { slug: 1, category_id: 1 });
const user = db.users.findOne({}, { email: 1 });
const bookmarker = db.bookmarks.findOne({}, { user_id: 1 });
const commented = db.comments.findOne({}, { article_id: 1 });

// ---------- Basic ----------

// Q-M01 (AP-01) open one article by its slug
show('Q-M01', db.articles.findOne({ slug: sample.slug }, { title: 1, slug: 1, published_at: 1, source_id: 1, category_id: 1 }));

// Q-M01b (AP-08) find an account by email, name and role only
show('Q-M01b', db.users.findOne({ email: user.email }, { _id: 0, name: 1, role: 1 }));

// Q-M02 (AP-02) newest 12 articles of one category, page 2
show('Q-M02', db.articles.find({ category_id: sample.category_id }, { title: 1, published_at: 1 })
  .sort({ published_at: -1 }).skip(12).limit(12).toArray());

// Q-M03 (AP-03) newest articles from active sources only
const activeSources = db.sources.find({ is_active: true }, { _id: 1 }).toArray().map((s) => s._id);
show('Q-M03', db.articles.find({ source_id: { $in: activeSources } }, { title: 1, published_at: 1 })
  .sort({ published_at: -1 }).limit(5).toArray());

// Q-M04 (AP-04) titles containing "kinh tế", case-insensitive
show('Q-M04', db.articles.find({ title: { $regex: 'kinh tế', $options: 'i' } }, { title: 1 }).limit(6).toArray());

// Q-M05 (AP-05) CRUD on a source: insert, update, read, delete (demo document only)
const demoFeed = 'https://example.invalid/report-demo.xml';
db.sources.deleteOne({ feed_url: demoFeed });
db.sources.insertOne({ _id: 'report-demo-source', name: 'Nguồn demo báo cáo', feed_url: demoFeed,
  url: 'https://example.invalid', is_active: false, prestige: 3, consecutive_failures: 0, created_at: new Date() });
db.sources.updateOne({ feed_url: demoFeed }, { $set: { prestige: 4, updated_at: new Date() } });
show('Q-M05 after insert+update', db.sources.findOne({ feed_url: demoFeed }, { name: 1, prestige: 1, is_active: 1 }));

// Q-M06 (AP-06) newest bookmarks of one user
show('Q-M06', bookmarker ? db.bookmarks.find({ user_id: bookmarker.user_id }).sort({ created_at: -1 }).limit(10).toArray() : 'no bookmarks yet');

// ---------- Advanced ----------

// Q-M07 (AP-07) top-level comments of one article with their reply count
show('Q-M07', commented ? db.comments.aggregate([
  { $match: { article_id: commented.article_id, parent_id: null } },
  { $sort: { created_at: -1 } },
  { $lookup: { from: 'comments', localField: '_id', foreignField: 'parent_id', as: 'replies' } },
  { $project: { body: 1, created_at: 1, reply_count: { $size: '$replies' } } },
]).toArray() : 'no comments yet');

// Q-M08 (AP-06) a user's bookmarks with the article title
show('Q-M08', bookmarker ? db.bookmarks.aggregate([
  { $match: { user_id: bookmarker.user_id } },
  { $sort: { created_at: -1 } },
  { $limit: 10 },
  { $lookup: { from: 'articles', localField: 'article_id', foreignField: '_id', as: 'article' } },
  { $unwind: '$article' },
  { $project: { _id: 0, saved_at: '$created_at', title: '$article.title', slug: '$article.slug' } },
]).toArray() : 'no bookmarks yet');

// Q-M09 (AP-21) admin dashboard: articles per category and top sources in one round trip
show('Q-M09', db.articles.aggregate([
  { $facet: {
    by_category: [
      { $group: { _id: '$category_id', articles: { $sum: 1 } } },
      { $lookup: { from: 'categories', localField: '_id', foreignField: '_id', as: 'c' } },
      { $project: { _id: 0, category: { $first: '$c.name' }, articles: 1 } },
      { $sort: { articles: -1 } },
    ],
    top_sources: [
      { $group: { _id: '$source_id', articles: { $sum: 1 }, latest: { $max: '$published_at' } } },
      { $sort: { articles: -1 } },
      { $limit: 5 },
      { $lookup: { from: 'sources', localField: '_id', foreignField: '_id', as: 's' } },
      { $project: { _id: 0, source: { $first: '$s.name' }, articles: 1, latest: 1 } },
    ],
    total: [{ $count: 'articles' }],
  } },
]).toArray());

// Q-M10 (AP-02) index proof: forced collection scan vs the ESR index {category_id: 1, published_at: -1}
const plan = (cursor) => {
  const e = cursor.explain('executionStats');
  const stages = [];
  for (let s = e.queryPlanner.winningPlan; s; s = s.inputStage || s.queryPlan) stages.push(s.stage + (s.indexName ? `(${s.indexName})` : ''));
  return { stages: stages.join(' <- '), docsExamined: e.executionStats.totalDocsExamined, ms: e.executionStats.executionTimeMillis };
};
show('Q-M10 before (no index, $natural hint)', plan(db.articles.find({ category_id: sample.category_id }).sort({ published_at: -1 }).limit(12).hint({ $natural: 1 })));
show('Q-M10 after (ESR index)', plan(db.articles.find({ category_id: sample.category_id }).sort({ published_at: -1 }).limit(12)));
show('Q-M10 slug lookup', plan(db.articles.find({ slug: sample.slug })));

// Q-M11 (AP-17) atomic increment, returns the updated document
show('Q-M11', db.sources.findOneAndUpdate(
  { feed_url: demoFeed },
  { $inc: { consecutive_failures: 1 }, $set: { last_fetch_outcome: 'failed' } },
  { returnDocument: 'after', projection: { name: 1, consecutive_failures: 1, last_fetch_outcome: 1 } },
));

// Clean up the Q-M05 demo document
show('Q-M05 delete', db.sources.deleteOne({ feed_url: demoFeed }));

// Q-M12 (báo cáo) Tìm kiếm toàn văn bằng text index và sắp xếp theo điểm khớp ($meta: textScore) trên bản sao vietfeed_restore.report_articles_text (không tạo text index trên vietfeed.articles)
const textDb = db.getSiblingDB('vietfeed_restore');
const textCol = textDb.report_articles_text;
textCol.drop();
const sampleArticles = db.articles.find(
  { title: { $exists: true, $type: 'string' } },
  { title: 1, description: 1, published_at: 1 },
).limit(500).toArray();
if (sampleArticles.length > 0) {
  textCol.insertMany(sampleArticles);
}
textCol.createIndex({ title: 'text', description: 'text' }, { name: 'report_title_desc_text', default_language: 'none' });
show('Q-M12 text search', textCol.find(
  { $text: { $search: '"kinh tế" công nghệ' } },
  { title: 1, score: { $meta: 'textScore' } },
).sort({ score: { $meta: 'textScore' } }).limit(5).toArray());

// Q-M13 (báo cáo) Cập nhật mảng lồng nhau bằng $push và khôi phục bằng $pull trên mảng quyền users.permissions của một tài khoản dev
const arrayUser = db.users.findOne({ 'permissions.0': { $exists: true }, permissions: { $type: 'array' } }, { email: 1, permissions: 1 })
  || db.users.findOne({ permissions: { $type: 'array' } }, { email: 1, permissions: 1 });
if (arrayUser) {
  const demoPerm = 'report.demo.permission';
  const afterPush = db.users.findOneAndUpdate(
    { _id: arrayUser._id },
    { $push: { permissions: demoPerm } },
    { returnDocument: 'after', projection: { email: 1, permissions: 1 } },
  );
  const afterPull = db.users.findOneAndUpdate(
    { _id: arrayUser._id },
    { $pull: { permissions: demoPerm } },
    { returnDocument: 'after', projection: { email: 1, permissions: 1 } },
  );
  show('Q-M13 $push + $pull revert', { email: arrayUser.email, afterPush: afterPush.permissions, afterPull: afterPull.permissions });
}
