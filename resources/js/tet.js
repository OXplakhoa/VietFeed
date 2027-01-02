// The Tết issue: the front page in full dress, articles and the study reader in a quiet one. Loaded only while the season is on.
import { startCover } from './tet/cover.js';
import { startDecor, startInside } from './tet/decor.js';
import { preparePlates } from './tet/kit.js';

// The branches come last and are most of the code, so they travel apart from what the first look needs.
const startBreeze = () => import('./tet/breeze.js').then((part) => part.startBreeze());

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
} else {
    preparePlates();
    startInside(whenReady);
    startBreeze();
}
