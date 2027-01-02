// What only a page with an article on it needs: reading options, the highlighter, sharing and the drum in the margin.
import { initArticleReading } from './article-reading';
import { initBronzeDrum } from './bronze-drum';
import { initHighlightLookup } from './highlight-lookup';
import { initSharePanel } from './share-panel';

initHighlightLookup();
initSharePanel();
initArticleReading();
initBronzeDrum();
