// The Tết issue of the front page. Loaded only while the season is on, and only there.
import { startBreeze } from './tet/breeze.js';
import { startCover } from './tet/cover.js';
import { startDecor } from './tet/decor.js';
import { preparePlates } from './tet/kit.js';

// Measured once the type is there, or soon after without it and once more when it comes.
const whenReady = (draw) => {
    Promise.race([document.fonts.ready, new Promise((done) => setTimeout(done, 800))]).then(draw);
    document.fonts.ready.then(draw);
};

if (document.querySelector('.vf-front')) {
    preparePlates();
    startCover(whenReady);
    startDecor(whenReady);
    startBreeze();
    // The page goes to press once a visit; the class is set in the head, before the first paint.
    setTimeout(() => document.documentElement.classList.remove('gp-press'), 1800);
}
