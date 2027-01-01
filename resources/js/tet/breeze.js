/* VietFeed, Tết issue: the breeze.
   The reader's hand (and the turning of the page) is the wind. It runs through a small field of air;
   printed branches bend in it, petals leave them, and come to rest on the lines of the newspaper.
   One WebGL canvas laid on the page, redrawn only while something moves. */
const TAU = Math.PI * 2;
const root = document.documentElement;
const calm = matchMedia('(prefers-reduced-motion: reduce)');
const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const mix = (a, b, t) => a + (b - a) * t;
const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16) / 255);

// Chance is seeded, so the branch is the same one on every visit. The order of the draws is part of the drawing:
// adding or removing one changes every flower after it.
let seed = 1;
function rnd() {
    seed = (seed + 0x6D2B79F5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
}
const ran = (a, b) => a + rnd() * (b - a);
const pick = (a) => a[(rnd() * a.length) | 0];
const bell = () => (rnd() + rnd() + rnd()) / 1.5 - 1;

// Hoa mai (Ochna integerrima): clear yellow petals, orange-red stamens, green buds, brown wood.
// The tree keeps its own colours in the dark; only the bare paper round it and the shadows belong to the page.
const TREE = {
    line: '#5a2a14', wood: '#9c6a40', mai: '#ffd414', maiLine: '#bd7a00', heart: '#dd4a12',
    bud: '#93b335', budLine: '#4f6a1c', leaf: '#8fae3c', cream: '#fff6d8',
};
const INKS = {
    light: { ...TREE, paper: '#fbf2df', shade: '#4a2211' },
    dark: { ...TREE, paper: '#2b1b16', shade: '#000000' },
};

/* ---------- the wood block: every flower, bud and leaf, cut once ---------- */
// Three masks in one picture: red = flat colour, green = drawn line, blue = the bare paper under both.
const CELL = 256, COLS = 8, ROWS = 2;
const CELLS = { open: [0, 1, 2, 3], side: [4, 5], half: [6, 7], bud: [8, 9, 10], leaf: [11, 12] };

function cutBlock() {
    const canvas = document.createElement('canvas');
    canvas.width = CELL * COLS;
    canvas.height = CELL * ROWS;
    const g = canvas.getContext('2d');
    g.fillStyle = '#000';
    g.fillRect(0, 0, canvas.width, canvas.height);
    g.globalCompositeOperation = 'lighter';
    g.lineCap = g.lineJoin = 'round';

    const cell = (i, draw) => {
        const x = (i % COLS) * CELL, y = ((i / COLS) | 0) * CELL;
        g.save();
        g.beginPath();
        g.rect(x, y, CELL, CELL);
        g.clip();
        g.translate(x + CELL / 2, y + CELL / 2);
        draw();
        g.restore();
    };
    const path = (draw) => {
        const p = new Path2D();
        draw(p);
        return p;
    };
    const fill = (p, ink) => {
        g.fillStyle = ink;
        g.fill(p);
    };
    const line = (p, w) => {
        g.strokeStyle = '#0f0';
        g.lineWidth = w;
        g.stroke(p);
    };
    const flat = (p) => {
        fill(p, '#f00');
        fill(p, '#00f');
        g.strokeStyle = '#00f';
        g.lineWidth = 12;
        g.stroke(p);
    };
    const dot = (x, y, r) => {
        g.fillStyle = '#0f0';
        g.beginPath();
        g.arc(x, y, r, 0, TAU);
        g.fill();
    };

    // One petal pointing up from the heart. Wavy, nicked, never twice the same.
    const petal = (L, W, nick) => {
        const a = ran(-.05, .05), b = ran(-.05, .05);
        return path((p) => {
            p.moveTo(0, -L * .14);
            p.bezierCurveTo(-W * .1, -L * .3, -W * (.95 + a), -L * .45, -W * (.96 + b), -L * .72);
            p.bezierCurveTo(-W * .96, -L * (.93 + a), -W * .4, -L * (1.05 + b), 0, -L * (1 - nick));
            p.bezierCurveTo(W * .36, -L * (1.06 + a), W * .98, -L * (.95 - b), W * (.96 - a), -L * .7);
            p.bezierCurveTo(W * (.93 - b), -L * .45, W * .1, -L * .3, 0, -L * .14);
            p.closePath();
        });
    };
    const veins = (L, W) => path((p) => {
        for (const k of [-.62, -.26, .1, .44, .68]) {
            const l = ran(.16, .3);
            p.moveTo(W * k, -L * (.93 - Math.abs(k) * .12));
            p.quadraticCurveTo(W * k * .8, -L * .8, W * k * .62, -L * (.93 - l - Math.abs(k) * .1));
        }
    });

    // Seen from the front: five petals, then their lines, then the stamens.
    const openFlower = () => {
        const R = 104, petals = [], tips = [], rays = 11, turn = ran(0, TAU);
        for (let i = 0; i < 5; i++) {
            g.save();
            g.rotate(turn + (i / 5) * TAU + ran(-.09, .09));
            const L = R * ran(.92, 1.04), W = R * .47 * ran(.92, 1.06), p = petal(L, W, .1);
            flat(p);
            petals.push([g.getTransform(), p, L, W]);
            g.restore();
        }
        for (const [m, p, L, W] of petals) {
            g.save();
            g.setTransform(m);
            line(p, 6.4);
            line(veins(L, W), 3.6);
            g.restore();
        }
        const stalks = path((p) => {
            for (let i = 0; i < rays; i++) {
                const a = (i / rays) * TAU + ran(-.14, .14), l = R * ran(.27, .44);
                p.moveTo(0, 0);
                p.lineTo(Math.sin(a) * l, -Math.cos(a) * l);
                tips.push([Math.sin(a) * l * 1.08, -Math.cos(a) * l * 1.08]);
            }
        });
        line(stalks, 3.6);
        tips.forEach(([x, y]) => dot(x, y, ran(4.6, 6.4)));
        dot(0, 0, R * .1);
    };

    // Seen from the side, foot at the bottom of the cell.
    const cup = (y) => {
        const p = path((q) => {
            q.moveTo(-17, y - 20);
            q.quadraticCurveTo(-13, y + 4, 0, y + 8);
            q.quadraticCurveTo(13, y + 4, 17, y - 20);
            q.quadraticCurveTo(8, y - 12, 0, y - 17);
            q.quadraticCurveTo(-8, y - 12, -17, y - 20);
            q.closePath();
        });
        fill(p, '#0f0');
        fill(p, '#00f');
        line(path((q) => { q.moveTo(0, y); q.lineTo(0, 116); }), 8);
    };
    const fan = (angles, L, W) => {
        g.save();
        g.translate(0, 62);
        angles.forEach((a, i) => {
            g.save();
            g.rotate(a);
            g.scale(1 - Math.abs(a) * .25, 1);
            const p = petal(L * ran(.94, 1.05), W, .08);
            if (i) { // knock out the lines of the petals behind
                g.save();
                g.globalCompositeOperation = 'multiply';
                fill(p, '#f0f');
                g.restore();
            }
            flat(p);
            line(p, 6.4);
            line(veins(L, W), 3.6);
            g.restore();
        });
        g.restore();
    };
    const stamens = (n, l) => {
        g.save();
        g.translate(0, 62);
        for (let i = 0; i < n; i++) {
            const a = mix(-.6, .6, i / (n - 1)) + ran(-.05, .05), r = l * ran(.88, 1.08);
            line(path((p) => { p.moveTo(0, -40); p.lineTo(Math.sin(a) * r, -Math.cos(a) * r); }), 3.6);
            dot(Math.sin(a) * r, -Math.cos(a) * r, 5);
        }
        g.restore();
    };

    const bud = (x, y, s, a) => {
        g.save();
        g.translate(x, y);
        g.rotate(a);
        g.scale(s, s);
        const body = path((q) => {
            q.moveTo(0, 0);
            q.bezierCurveTo(-40, -10, -42, -66, 0, -96);
            q.bezierCurveTo(42, -66, 40, -10, 0, 0);
            q.closePath();
        });
        flat(body);
        line(body, 7 / s);
        line(path((q) => {
            q.moveTo(-4, -92);
            q.bezierCurveTo(-18, -62, -12, -30, 2, -10);
            q.moveTo(8, -84);
            q.bezierCurveTo(22, -60, 20, -40, 13, -24);
        }), 4.4 / s);
        fill(path((q) => {
            q.moveTo(-25, -24);
            q.quadraticCurveTo(-16, 6, 0, 8);
            q.quadraticCurveTo(16, 6, 25, -24);
            q.lineTo(9, -13);
            q.lineTo(0, -30);
            q.lineTo(-9, -13);
            q.closePath();
        }), '#0f0');
        g.restore();
    };
    const stalk = (x, y) => line(path((q) => {
        q.moveTo(0, 116);
        q.quadraticCurveTo(x * .2, mix(116, y, .6), x, y);
    }), 8);

    // A leaf from the foot at the bottom, half of it cut dark.
    const leaf = (L, W, bow) => {
        const at = (t, s) => {
            const w = W * Math.pow(Math.sin(Math.PI * Math.pow(t, .72)), .9);
            return [bow * Math.sin(Math.PI * t) + s * w, 112 - L * t];
        };
        const body = path((q) => {
            q.moveTo(...at(0, 0));
            for (let i = 1; i <= 24; i++) q.lineTo(...at(i / 24, 1));
            for (let i = 24; i >= 0; i--) q.lineTo(...at(i / 24, -1));
            q.closePath();
        });
        flat(body);
        line(body, 5.6);
        line(path((q) => {
            q.moveTo(0, 118);
            for (let i = 0; i <= 22; i++) q.lineTo(...at(i / 24, 0));
        }), 4.6);
        line(path((q) => {
            for (let i = 2; i < 22; i += 1.55) {
                const [a, b] = at(i / 24, .06), [x, y] = at(Math.min(1, i / 24 + .085), .9);
                q.moveTo(a, b);
                q.quadraticCurveTo(mix(a, x, .7), mix(b, y, .4), x, y);
            }
        }), 3.8);
    };

    seed = 88;
    CELLS.open.forEach((i) => cell(i, openFlower));
    CELLS.side.forEach((i, j) => cell(i, () => {
        fan([-1.25, 1.2, -.62, .66], 118, 48);
        stamens(7, 128);
        fan(j ? [-.3, .34] : [.06], 98, 50);
        cup(62);
    }));
    CELLS.half.forEach((i, j) => cell(i, () => {
        fan(j ? [-.55, .5, -.02] : [-.42, .46, .1], 112, 42);
        cup(62);
    }));
    cell(CELLS.bud[0], () => { stalk(0, 66); bud(0, 66, 1, 0); });
    cell(CELLS.bud[1], () => { stalk(-34, 48); stalk(38, 66); bud(-34, 48, .9, -.3); bud(38, 66, .68, .5); });
    cell(CELLS.bud[2], () => { stalk(4, 60); bud(4, 60, .74, .12); });
    cell(CELLS.leaf[0], () => leaf(214, 40, -10));
    cell(CELLS.leaf[1], () => leaf(214, 40, 12));
    return canvas;
}

/* ---------- shaders ---------- */
const PETAL = 0, STAMEN = 1;
const PETAL_VS = `#version 300 es
precision highp float;
layout(location=0) in vec2 grid;  // s: 0 centre..1 rim, t: angle from the tip
layout(location=1) in vec4 place; // x y z size
layout(location=2) in vec4 turn;  // rx ry rz kind (0 petal, 1 stamens)
layout(location=3) in vec4 bend;  // curl, cup, twist, seed
layout(location=4) in vec4 ink;   // rgb, 1 = shadow
layout(location=5) in float az;   // place of a petal in its flower, -1 = alone
layout(location=6) in float al;   // how solid: thinner over words
uniform vec4 view;                // width, height, top, layers
out vec2 p; out vec3 nrm; out vec3 col; out float rim; out float soft;
flat out float fade; flat out float kind; flat out float shadow; flat out float sd;
vec2 outline(float t,float s){
  float st=sin(t),ct=cos(t),a=abs(t);
  if(kind>.5) return vec2(st*.5,.5+ct*.5);
  float w=.46+.04*sin(s*2.3);
  return vec2(
    w*st*(1.+.42*ct)*(1.-.45*exp(-pow((a-3.1416)/.8,2.))),
    .5+.5*ct-.06*exp(-a*a/.02)+.014*sin(9.*t+s)*(.5+.5*ct));
}
vec3 shape(vec2 q,float s){
  float y=q.y-.5,c=bend.x,x=q.x,u=bend.y;
  vec3 v;
  v.x=abs(u)>.02?sin(u*x)/u:x;
  float zx=abs(u)>.02?(1.-cos(u*x))/u:0.;
  float ya=abs(c)>.02?sin(c*y)/c:y,za=abs(c)>.02?(1.-cos(c*y))/c:0.;
  v.y=ya-zx*sin(c*y);
  v.z=za+zx*cos(c*y)+.03*sin(q.y*9.+x*5.+bend.w)*s*s;
  float tw=bend.z*y;
  v.xz=mat2(cos(tw),-sin(tw),sin(tw),cos(tw))*v.xz;
  if(az>-.5){
    float o=.42;
    v.y+=.56;
    v.yz=mat2(cos(o),sin(o),-sin(o),cos(o))*v.yz;
    v.xy=mat2(cos(az),sin(az),-sin(az),cos(az))*v.xy;
  }
  return v;
}
mat3 spin(vec3 r){
  vec3 c=cos(r),s=sin(r);
  return mat3(c.z,s.z,0,-s.z,c.z,0,0,0,1)*mat3(c.y,0,-s.y,0,1,0,s.y,0,c.y)*mat3(1,0,0,0,c.x,s.x,0,-s.x,c.x);
}
void main(){
  fade=al; kind=turn.w; shadow=ink.a; sd=bend.w; col=ink.rgb;
  float px=place.w,s=grid.x;
  soft=shadow>.5?clamp((1.2+place.z*.42)/px,.05,.9):0.;
  vec2 c=vec2(0,.52);
  vec2 q=c+(outline(grid.y,bend.w)-c)*(shadow>.5?s*(1.+soft*.55):s*(1.+.6/px));
  rim=1.-s; p=q;
  vec3 v=shape(q,s);
  float e=.02;
  vec3 n=normalize(cross(shape(q+vec2(e,0),s)-v,shape(q+vec2(0,e),s)-v));
  mat3 R=spin(turn.xyz);
  v=R*v; nrm=R*n;
  vec2 xy=place.xy+vec2(v.x,-v.y)*px;
  if(shadow>.5) xy+=vec2(.42,.74)*(place.z*.62+max(0.,v.z*px*.3)+.9);
  float slab=(float(gl_InstanceID)+.5+(shadow>.5?0.:clamp(v.z*.3,-.45,.45)))/view.w;
  gl_Position=vec4(xy.x/view.x*2.-1.,1.-(xy.y-view.z)/view.y*2.,1.-2.*slab,1.);
}`;
const PETAL_FS = `#version 300 es
precision highp float;
in vec2 p; in vec3 nrm; in vec3 col; in float rim; in float soft;
flat in float fade; flat in float kind; flat in float shadow; flat in float sd;
uniform float dark; uniform vec3 heart; uniform vec3 line; uniform vec3 paper;
out vec4 o;
float hash(vec2 q){ return fract(sin(dot(q,vec2(127.1,311.7)))*43758.5453); }
float seg(vec2 q,vec2 b){ return length(q-b*clamp(dot(q,b)/dot(b,b),0.,1.)); }
vec4 shade(){
  if(kind>.5) discard;
  float a=smoothstep(0.,clamp(soft*1.7,.08,1.),rim)*mix(.30,.62,dark)*mix(1.,.34,clamp(soft*1.25,0.,1.));
  if(a<.004) discard;
  return vec4(col*a,a);
}
vec4 stamens(float e){ // drawn line only
  vec2 q=(p-vec2(0,.5))*2.;
  float k=floor(atan(q.x,q.y)/6.2831853*11.+.5),h=hash(vec2(k,sd)),a=(k+(h-.5)*.4)/11.*6.2831853,L=.56+.3*h;
  vec2 d=vec2(sin(a),cos(a));
  float m=min(min(seg(q,d*L)-.03,length(q-d*L)-.085),length(q)-.17);
  float c=1.-smoothstep(-e,e,m);
  if(c<.02) discard;
  return vec4(heart*c,c);
}
vec4 petal(){
  float cover=smoothstep(0.,max(fwidth(rim),.001)*1.4,rim);
  vec3 n=normalize(nrm);
  bool face=n.z>0.;
  if(!face) n=-n;
  float lit=dot(n,normalize(vec3(-.45,.62,.72)));
  vec3 c=face?col:mix(col,paper,.45); // the back took less ink
  // light is cut, not blended: rows of strokes where the petal turns away
  float rowsY=p.y*11.+p.x*p.x*9.,w=clamp((.62-lit)*1.15,0.,.62);
  float aw=max(fwidth(rowsY),.001);
  float hat=1.-smoothstep(w*.5-aw*.5,w*.5+aw*.5,abs(fract(rowsY)-.5));
  hat*=step(.02,w)*(1.-smoothstep(.45,1.1,aw));
  c=mix(c,line,hat*.55);
  c=mix(c,line,smoothstep(.45,1.1,aw)*w*.4);
  float fan=atan(p.x,p.y+.35)*13.;
  float vw=max(fwidth(fan),.001);
  float vein=(1.-smoothstep(.07,.07+vw,abs(fract(fan)-.5)))
    *smoothstep(.52+.2*hash(vec2(floor(fan),sd)),.92,p.y)*smoothstep(1.3,.4,vw);
  c=mix(c,line,vein*.8);
  float edge=1.-smoothstep(.06,.06+max(fwidth(rim),.001)*1.2,rim*(.8+.4*step(0.,p.x)));
  c=mix(c,line,edge);
  if(cover<.02) discard;
  return vec4(c*cover,cover);
}
void main(){
  float e=max(length(fwidth(p))*.7,.001);
  o=(shadow>.5?shade():kind>.5?stamens(e):petal())*fade;
}`;

// Wood: a ribbon, with the graver's strokes on its shaded side.
const WOOD_VS = `#version 300 es
precision highp float;
layout(location=0) in vec4 a; layout(location=1) in vec2 b;
uniform vec4 view; uniform vec2 plate;
out vec3 k; out float side;
void main(){
  k=vec3(a.zw,b.x); side=b.y;
  vec2 q=a.xy+plate;
  gl_Position=vec4(q.x/view.x*2.-1.,1.-(q.y-view.z)/view.y*2.,0.,1.);
}`;
const WOOD_FS = `#version 300 es
precision highp float;
in vec3 k; in float side; // k: across in px, along in px, half width
uniform vec3 line; uniform vec3 body; uniform float flatPlate;
out vec4 o;
float hash(float n){ return fract(sin(n*91.17)*4375.85); }
void main(){
  float h=k.z,d=h-abs(k.x);
  float cover=clamp(d+.5,0.,1.);
  if(cover<=0.) discard;
  if(flatPlate>.5){ if(h<1.7) discard; o=vec4(body*cover,cover); return; }
  float v=k.x/h*side; // +1 on the shaded edge
  float ink=1.;
  if(h>=1.7){
    float lw=clamp(h*.22,.75,1.5)*(v>0.?1.35:.8);
    ink=1.-smoothstep(lw-.5,lw+.5,d);
    float u=k.y/3.6+v*v*.55;
    float reach=mix(-.35,.55,hash(floor(u)));
    float w=.22*smoothstep(reach,1.,v)+.05;
    float aw=max(fwidth(u),.001);
    ink=max(ink,(1.-smoothstep(w,w+aw,abs(fract(u)-.5)))*smoothstep(reach-.05,reach+.1,v)*step(2.4,h));
    // bark, broken strokes along the limb
    float g=k.y/17.+floor((v+1.)*2.)*.37;
    float gi=floor(g);
    float gx=abs((v+.55*(hash(gi+7.)-.6)))*h;
    ink=max(ink,(1.-smoothstep(.35,1.05,gx))*step(.45,hash(gi))*step(abs(fract(g)-.5),.32)*step(4.,h));
  }
  o=vec4(mix(body,line,ink)*cover,cover);
}`;

// Flowers, buds and leaves on the branch, printed from the block. mode: 1 open flower, 2 from the side, 3 green.
const PRINT_VS = `#version 300 es
precision highp float;
layout(location=0) in vec2 c;
layout(location=1) in vec4 a; // x y angle size
layout(location=2) in vec4 b; // cell, foot, nod, mirror
layout(location=3) in vec4 f; // rgb, mode
uniform vec4 view; uniform vec2 plate;
out vec2 uv; out vec2 uf; flat out vec3 col; flat out vec4 lim; flat out float mode;
void main(){
  vec2 q=vec2(c.x*2.-1.,c.y*2.-1.);
  vec2 l=vec2(q.x*b.w,(q.y-b.y*.88)*b.z)*a.w;
  float s=sin(a.z),n=cos(a.z);
  vec2 xy=a.xy+vec2(n*l.x-s*l.y,s*l.x+n*l.y);
  vec2 dim=vec2(${COLS}.,${ROWS}.);
  vec2 cell=vec2(mod(b.x,dim.x),floor(b.x/dim.x));
  uv=(cell+c)/dim;
  vec2 back=vec2(n*plate.x+s*plate.y,-s*plate.x+n*plate.y)/a.w*.5;
  back.x*=b.w; back.y/=b.z;
  uf=uv-back/dim;
  lim=vec4(cell/dim,(cell+1.)/dim);
  col=f.rgb; mode=f.w;
  gl_Position=vec4(xy.x/view.x*2.-1.,1.-(xy.y-view.z)/view.y*2.,0.,1.);
}`;
const PRINT_FS = `#version 300 es
precision highp float;
in vec2 uv; in vec2 uf; flat in vec3 col; flat in vec4 lim; flat in float mode;
uniform sampler2D block; uniform vec3 paper; uniform vec3 maiLine; uniform vec3 heart; uniform vec3 budLine;
out vec4 o;
void main(){
  vec3 m=texture(block,uv).rgb;
  vec2 inset=vec2(.001,.002);
  float f=texture(block,clamp(uf,lim.xy+inset,lim.zw-inset)).r;
  float far=length((uv-lim.xy)/(lim.zw-lim.xy)-.5); // from the heart of an open flower
  vec3 ink=mode>2.5?budLine:maiLine,tint=col;
  if(mode<1.5){
    ink=mix(maiLine,heart,1.-smoothstep(.17,.23,far));
    tint=mix(col,vec3(1.,.70,.06),1.-smoothstep(.02,.26,far));
  }
  vec4 c=vec4(paper,1.)*m.b;
  c=mix(c,vec4(tint,1.),f);
  c=mix(c,vec4(ink,1.),m.g);
  if(c.a<.01) discard;
  o=c;
}`;
const PROGRAMS = [['petal', PETAL_VS, PETAL_FS], ['wood', WOOD_VS, WOOD_FS], ['print', PRINT_VS, PRINT_FS]];

function program(gl, vs, fs) {
    const pr = gl.createProgram();
    for (const [type, src] of [[gl.VERTEX_SHADER, vs], [gl.FRAGMENT_SHADER, fs]]) {
        const s = gl.createShader(type);
        gl.shaderSource(s, src);
        gl.compileShader(s);
        gl.attachShader(pr, s);
    }
    gl.linkProgram(pr);
    return pr;
}

function uniforms(gl, pr) { // asking for a uniform waits for the compiler, so this comes later
    if (!gl.getProgramParameter(pr, gl.LINK_STATUS) && !gl.isContextLost()) throw new Error(gl.getProgramInfoLog(pr));
    const n = gl.getProgramParameter(pr, gl.ACTIVE_UNIFORMS) || 0, u = {};
    for (let i = 0; i < n; i++) {
        const { name } = gl.getActiveUniform(pr, i);
        u[name] = gl.getUniformLocation(pr, name);
    }
    return { pr, u };
}

/* ---------- the page: what is taken by words, what can be landed on ---------- */
// Text in here floats over the page or is not shown, so petals need not mind it.
const NOT_PAGE = '.vf-bar,.vf-search,.vf-modal-backdrop,.vf-ticker-popover,#vf-ticker-popover,#toast-container,.xc,script,style';
const KEEP_CLEAR = '.vf-mast button,.vf-mast a,.vf-ticker,.vf-save,.vf-media,[class*=tt-an]';

function pageBox(el) {
    const r = el.getBoundingClientRect();
    return { x: r.left, y: r.top + scrollY, w: r.width, h: r.height };
}

function readWords() {
    const taken = [], sizes = new Map(), range = document.createRange(), sy = scrollY;
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, (n) => {
        if (n.nodeType === Node.TEXT_NODE) return n.data.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
        return n.matches(NOT_PAGE) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
    });
    for (let n; (n = walk.nextNode());) {
        const par = n.parentElement;
        if (!sizes.has(par)) sizes.set(par, parseFloat(getComputedStyle(par).fontSize));
        range.selectNodeContents(n);
        for (const r of range.getClientRects()) {
            if (r.width <= 2) continue;
            const lead = Math.max(0, (r.height - sizes.get(par) * 1.08) / 2);
            taken.push({ x: r.left, y: r.top + sy + lead, w: r.width, h: r.height - lead * 2, word: true });
        }
    }
    return taken;
}

function readLedges(W, frame, frameBox) {
    const ledges = [];
    // line: where the edge lies, from the top; inner: the element that gives the width
    const add = (el, weight, line = 0, inner = el) => {
        if (!el || !el.offsetWidth) return;
        const b = pageBox(inner), x = Math.max(b.x, 0), w = Math.min(b.x + b.w, W) - x, y = pageBox(el).y + line;
        if (w < 70 || ledges.some((l) => Math.abs(l.y - y) < 30 && l.x < x + w && x < l.x + l.w)) return;
        ledges.push({ el, x, y, w, weight, rest: [] });
    };
    add(document.querySelector('.vf-sections'), 1);
    document.querySelectorAll('.vf-media').forEach((el) => { if (el.offsetWidth > 150) add(el, 1); });
    document.querySelectorAll('.vf-lead .gp-doi').forEach((el) => add(el, .8));
    const column = document.querySelector('.vf-front') || document.body;
    document.querySelectorAll('.vf-morning-band,.vf-story-band,footer.vf-footer').forEach((el) => add(el, .7, 9, column));
    if (frameBox) {
        const { x, r, b } = frameBox;
        ledges.push({ el: frame, x: x + 40, y: b - 29, w: r - x - 80, weight: .8, rest: [] });
    }
    return ledges.sort((a, b) => a.y - b.y);
}

// An article has no front to dress. Wide: a branch in each margin, fixed to the window. Narrow: one sprig over the masthead.
function readInside(text) {
    const W = root.clientWidth, vh = innerHeight, all = { W, frame: null, words: () => false, ledges: [], inside: true };
    const sheet = document.querySelector('.hoc-page'), main = sheet || document.querySelector('.vf-article-main');
    const side = document.querySelector('.vf-article-side,.hoc-side-book');
    if (!main || W < 1200) {
        const keep = [...document.querySelectorAll('.vf-mast button,.vf-mast a,.vf-ticker,.tt-an')].filter((el) => el.offsetWidth).map(pageBox);
        const free = (x0, y0, x1, y1) => !keep.some((t) => t.x < x1 && t.x + t.w > x0 && t.y < y1 && t.y + t.h > y0);
        return { ...all, H: 240, free, site: [W, keep.map((t) => [t.x, t.y])].flat(3).map(Math.round).join() };
    }
    const m = pageBox(main), b = pageBox(text), gap = sheet ? 6 : 26;
    const list = side && side.offsetWidth ? side.offsetHeight + m.y + (parseFloat(getComputedStyle(side).marginTop) || 0) : 0;
    // All open when the end of the text is in view; a short text still takes half a window of scrolling.
    const end = clamp(Math.max(vh * .5, b.y + b.h - vh * .9), 1, Math.max(1, document.body.offsetHeight - vh));
    const beside = { l: m.x - gap, r: m.x + m.w + gap, list, sky: Math.max(m.y, pageBox(document.querySelector('.vf-mast')).h) + 44 };
    return {
        ...all, H: vh, beside, end, free: () => true,
        site: [W, vh, beside.l, beside.r, list, beside.sky].map(Math.round).join(),
    };
}

function readPage() {
    const text = document.querySelector('.vf-article-body,.hoc-spread');
    if (!document.querySelector('.vf-front') && text) return readInside(text);
    const W = root.clientWidth, taken = readWords();
    document.querySelectorAll(KEEP_CLEAR).forEach((el) => {
        if (!el.closest('.vf-sections') && el.offsetWidth) taken.push(pageBox(el));
    });
    // kept in rows of 100px, so a question only looks at its own part of the page
    const rows = new Map();
    for (const t of taken) {
        for (let r = Math.floor(t.y / 100); r <= Math.floor((t.y + t.h) / 100); r++) {
            if (!rows.has(r)) rows.set(r, []);
            rows.get(r).push(t);
        }
    }
    const free = (x0, y0, x1, y1) => {
        for (let r = Math.floor(y0 / 100); r <= Math.floor(y1 / 100); r++) {
            for (const t of rows.get(r) || []) {
                if (t.x < x1 && t.x + t.w > x0 && t.y < y1 && t.y + t.h > y0) return false;
            }
        }
        return true;
    };
    const words = (x, y) => (rows.get(Math.floor(y / 100)) || [])
        .some((t) => t.word && x > t.x - 9 && x < t.x + t.w + 9 && y > t.y - 9 && y < t.y + t.h + 9);

    const plate = document.querySelector('.gp-frame:not(.is-strip) .gp-plate'), b = plate && pageBox(plate);
    const frame = b && b.w > 200 ? { x: b.x, y: b.y, r: b.x + b.w, b: b.y + b.h } : null;
    // Everything the branches were fitted to: while this stays the same, so do they.
    const reach = frame ? frame.y + 760 : 200;
    const site = [W, frame && Object.values(frame), taken.filter((t) => t.y < reach).map((t) => [t.x, t.y, t.w, t.h])]
        .flat(3).map((v) => Math.round(v)).join();
    // The body, not scrollHeight: our own canvas would hold a shrinking page open.
    const H = Math.max(document.body.offsetTop + document.body.offsetHeight, innerHeight);
    return { W, H, frame, site, free, words, ledges: readLedges(W, plate, frame) };
}

/* ---------- the air ---------- */
function makeAir() {
    const NX = 22, NY = 13;
    const ux = new Float32Array(NX * NY), uy = new Float32Array(NX * NY);
    const bx = new Float32Array(NX * NY), by = new Float32Array(NX * NY);
    const air = { gx: 0, gy: 0, still: true };
    const out = [0, 0];
    let W = 1, cw = 1, ch = 1;
    const read = (a, x, y) => {
        x = clamp(x, 0, NX - 1.001);
        y = clamp(y, 0, NY - 1.001);
        const i = x | 0, j = y | 0, f = x - i, g = y - j, k = j * NX + i;
        return (a[k] * (1 - f) + a[k + 1] * f) * (1 - g) + (a[k + NX] * (1 - f) + a[k + NX + 1] * f) * g;
    };
    air.size = (w, h) => {
        W = w;
        cw = w / (NX - 1);
        ch = h / (NY - 1);
    };
    air.at = (x, y) => {
        x /= cw;
        y /= ch;
        out[0] = clamp(read(ux, x, y) + air.gx, -2.4, 2.4);
        out[1] = clamp(read(uy, x, y) + air.gy, -2.4, 2.4);
        return out;
    };
    // A stroke of the hand from a to b; v is its speed as wind, soft round the edges.
    air.push = (x0, y0, x1, y1, vx, vy, dt) => {
        const hold = 1 - Math.exp(-dt * 26), room = 1 - Math.exp(-dt * 6);
        const R = clamp(W * .11, 90, 190), dx = x1 - x0, dy = y1 - y0, l2 = dx * dx + dy * dy || 1;
        for (let j = 0; j < NY; j++) {
            for (let i = 0; i < NX; i++) {
                const px = i * cw, py = j * ch, k = j * NX + i;
                const u = clamp(((px - x0) * dx + (py - y0) * dy) / l2);
                const d2 = (px - x0 - dx * u) ** 2 + (py - y0 - dy * u) ** 2;
                const w = Math.exp(-d2 / (R * R)) * hold;
                if (w <= .01) continue;
                ux[k] += (vx - ux[k]) * w;
                uy[k] += (vy - uy[k]) * w;
            }
        }
        // the rest of the room feels a little of it
        air.all(vx * .3, vy * .2, room);
    };
    air.all = (vx, vy, k) => {
        air.gx += (vx - air.gx) * k;
        air.gy += (vy - air.gy) * k;
        air.still = false;
    };
    air.step = (dt) => {
        if (air.still) return;
        const fade = Math.exp(-dt / .62), run = 620 * dt, spread = Math.min(.2, dt * 5);
        let top = 0;
        for (let j = 0; j < NY; j++) { // carried along by itself
            for (let i = 0; i < NX; i++) {
                const k = j * NX + i, x = i - ux[k] * run / cw, y = j - uy[k] * run / ch;
                bx[k] = read(ux, x, y);
                by[k] = read(uy, x, y);
            }
        }
        for (let j = 0; j < NY; j++) { // and spreading into its neighbours
            for (let i = 0; i < NX; i++) {
                const k = j * NX + i, l = i ? k - 1 : k, r = i < NX - 1 ? k + 1 : k;
                const u = j ? k - NX : k, d = j < NY - 1 ? k + NX : k;
                ux[k] = (bx[k] + ((bx[l] + bx[r] + bx[u] + bx[d]) / 4 - bx[k]) * spread) * fade;
                uy[k] = (by[k] + ((by[l] + by[r] + by[u] + by[d]) / 4 - by[k]) * spread) * fade;
                top = Math.max(top, Math.abs(ux[k]) + Math.abs(uy[k]));
            }
        }
        air.gx *= Math.exp(-dt / .75);
        air.gy *= Math.exp(-dt / .55);
        if (top + Math.abs(air.gx) + Math.abs(air.gy) < .012) {
            ux.fill(0);
            uy.fill(0);
            air.gx = air.gy = 0;
            air.still = true;
        }
    };
    return air;
}

/* ---------- branches: joints with a spring in each ---------- */
// A tree is a flat list; a joint only knows its parent, so one pass from the root moves everything.
const newTree = () => ({ joints: [], chains: [], prints: [], x: 0, y: 0, box: [0, 0, 0, 0] });

function addChain(t, from, steps) { // steps: [angle on the page at rest, length, half width]
    const ids = [];
    let par = from;
    for (const [abs, len, r] of steps) {
        const pr = par < 0 ? null : t.joints[par], thin = clamp(1 - r / 9), f = mix(.62, 1.05, thin);
        t.joints.push({
            par, len, r, abs0: abs, rel: abs - (pr ? pr.abs0 : 0), a: abs, x: 0, y: 0,
            th: 0, w: 0, acc: 0, wx: 0, wy: 0, ph: ran(0, TAU),
            k: (TAU * f) ** 2, c: 2 * mix(.52, .4, thin) * TAU * f, give: .017 + .1 * thin * thin,
        });
        par = t.joints.length - 1;
        ids.push(par);
    }
    t.chains.push({ from, ids, seed: ran(0, 999) });
    return ids;
}

function addPrint(t, j, at, cell, size, angle, ink, o) {
    t.prints.push({
        j, at, cell, size, a0: angle, a: angle, ink, foot: 1, off: 0, x: 0, y: 0, th: 0, w: 0, nod: 1,
        f: ran(.9, 1.35), mirror: rnd() < .5 ? -1 : 1, ph: ran(0, TAU), ...o,
    });
}

// Mai grows in short straight runs that change their mind at every knot.
function dress(t, ids, k, thick) {
    const flower = (j, at, ang, big) => {
        const s = k * big * ran(.88, 1.12);
        rnd(); // not used, but it keeps its place in the order of the draws
        const q = rnd(), first = t.prints.length;
        if (t.blooms && q < .74) addPrint(t, j, at, pick(CELLS.bud), 12 * s, ang, 'bud', { give: .4 });
        if (q < .56) {
            const size = 17.5 * s;
            addPrint(t, j, at, pick(CELLS.open), size, ran(0, TAU), 'mai', {
                foot: 0, off: ran(3, 8) * k, side: ang, give: .4, open: true,
            });
        } else if (q < .74) addPrint(t, j, at, pick(CELLS.side), 17 * s, ang, 'mai', { give: .55, open: true });
        else if (q < .86) addPrint(t, j, at, pick(CELLS.half), 15 * s, ang, 'mai', { give: .5 });
        else addPrint(t, j, at, pick(CELLS.bud), 11 * s, ang, 'bud', { give: .4 });
        if (!t.blooms || q >= .74) return;
        const bud = t.prints[first], bloom = t.prints[first + 1];
        bud.into = bloom; // the bud this flower comes out of
        Object.assign(bloom, { when: rnd(), bl: 0 });
    };
    ids.forEach((id, i) => {
        const j = t.joints[id], s = rnd() < .5 ? 1 : -1, a = j.abs0 + Math.PI / 2;
        if (j.r > thick) {
            if (rnd() < .55) {
                flower(id, 1, a + s * ran(.7, 1.2), .95);
                if (rnd() < .6) addPrint(t, id, .9, pick(CELLS.bud), 10 * k, a - s * ran(.6, 1), 'bud', { give: .3 });
            }
            return;
        }
        if (rnd() < .64) flower(id, 1, a + s * ran(.5, 1.1), 1);
        if (rnd() < .26) flower(id, ran(.4, .7), a - s * ran(.6, 1.2), .84);
        if (rnd() < .5) addPrint(t, id, ran(.3, .9), pick(CELLS.bud), 10.5 * k, a - s * ran(.5, 1), 'bud', { give: .35 });
        if (rnd() < .22) addPrint(t, id, 1, pick(CELLS.leaf), 13 * k, a + s * ran(.2, .7), 'leaf', { give: .8 });
        if (i === ids.length - 1) {
            addPrint(t, id, 1, pick(CELLS.bud), 11.5 * k, a + ran(-.2, .2), 'bud', { give: .4 });
            if (rnd() < .5) addPrint(t, id, 1, pick(CELLS.leaf), 12 * k, a + s * .6, 'leaf', { give: .8 });
        }
    });
}

function limb(pts, r0, r1) { // points on the page to [angle, length, half width]
    const out = [], n = pts.length - 1;
    for (let i = 0; i < n; i++) {
        const [x0, y0] = pts[i], [x1, y1] = pts[i + 1];
        const a = Math.atan2(y1 - y0, x1 - x0), l = Math.hypot(x1 - x0, y1 - y0);
        const r = (q) => mix(r0, r1, Math.pow((i + q) / n, .8));
        const cut = ran(.4, .62), kink = ran(.1, .2) * (i % 2 ? 1 : -1); // a knot in every run
        out.push([a + kink, l * cut, r(0) * ran(.94, 1.1)]);
        out.push([a - kink * cut / (1 - cut), l * (1 - cut), r(.5) * ran(.9, 1.06)]);
    }
    return out;
}

function twig(t, from, a, n, len, r, k) {
    const steps = [];
    let s = rnd() < .5 ? 1 : -1;
    for (let i = 0; i < n; i++) {
        steps.push([a + s * ran(.12, .42), len * ran(.7, 1.15) * mix(1, .7, i / n), mix(r, .9, i / Math.max(1, n - 1))]);
        s = -s;
        rnd(); // not used, but it keeps its place in the order of the draws
    }
    const ids = addChain(t, from, steps);
    dress(t, ids, k, 3);
    return ids;
}

function blossomLimb(t, pts, k, r0, r1, density) {
    const main = addChain(t, -1, limb(pts, r0, r1));
    [t.x, t.y] = pts[0];
    main.forEach((id, i) => {
        if (i < 2) return;
        const j = t.joints[id], go = i / main.length;
        if (rnd() >= (.5 + go * .35) * density) return;
        const s = i % 2 ? 1 : -1;
        const ids = twig(t, id, j.abs0 + s * ran(.6, 1.15), rnd() < .5 ? 3 : 4, 25 * k * ran(.8, 1.25), Math.max(1.4, j.r * .5), k);
        if (rnd() < .45 * density) twig(t, ids[1], t.joints[ids[1]].abs0 - s * ran(.6, 1), 2, 19 * k, 1.3, k);
    });
    dress(t, main.slice(1), k, 3.4);
}

function moveJoint(t, j, p, dt, ease, air, sy, time) {
    j.x = p ? p.x + Math.cos(p.a) * p.len : t.x;
    j.y = p ? p.y + Math.sin(p.a) * p.len : t.y;
    if (dt) {
        const w = air.at(j.x, j.y - sy), q = 1 / (1 + .5 * Math.hypot(w[0], w[1]));
        j.wx += (w[0] * q - j.wx) * ease;
        j.wy += (w[1] * q - j.wy) * ease;
        const gust = 1 + .16 * Math.sin(time * 2.3 + j.ph);
        const lean = (Math.cos(j.a) * j.wy - Math.sin(j.a) * j.wx) * gust;
        j.acc = -j.k * j.th - j.c * j.w + j.k * j.give * lean - (p ? p.acc * .32 : 0);
        j.w += j.acc * dt;
        j.th += j.w * dt;
    }
    j.a = (p ? p.a : 0) + j.rel + j.th;
}

function movePrint(q, j, dt, time) {
    const turn = j.a - j.abs0;
    q.x = j.x + Math.cos(j.a) * j.len * q.at;
    q.y = j.y + Math.sin(j.a) * j.len * q.at;
    if (q.off) {
        const s = q.side + turn;
        q.x += Math.sin(s) * q.off;
        q.y -= Math.cos(s) * q.off;
    }
    q.a = q.a0 + turn + q.th;
    if (!dt) return;
    const { wx, wy } = j, up = q.a - Math.PI / 2, k = (TAU * q.f) ** 2;
    const gust = 1 + .22 * Math.sin(time * 3.1 + q.ph) * Math.min(1.2, Math.hypot(wx, wy));
    const lean = q.foot ? Math.cos(up) * wy - Math.sin(up) * wx : wx * .7 + wy * .3;
    const acc = -k * q.th - 2 * .46 * TAU * q.f * q.w + k * q.give * lean * gust - j.acc * .15;
    q.w += acc * dt;
    q.th = clamp(q.th + q.w * dt, -1.5, 1.5);
    q.nod = 1 - Math.min(.34, Math.abs(q.th) * .5);
}

function moveTree(t, dt, air, sy, time) { // returns how lively it still is
    const J = t.joints, ease = 1 - Math.exp(-dt * 7);
    let life = 0, x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
    for (const j of J) {
        moveJoint(t, j, j.par < 0 ? null : J[j.par], dt, ease, air, sy, time);
        life = Math.max(life, Math.abs(j.w) * .5 + Math.abs(j.th) * 2);
        x0 = Math.min(x0, j.x);
        x1 = Math.max(x1, j.x);
        y0 = Math.min(y0, j.y);
        y1 = Math.max(y1, j.y);
    }
    for (const q of t.prints) {
        movePrint(q, J[q.j], dt, time);
        life = Math.max(life, Math.abs(q.w) * .25 + Math.abs(q.th));
    }
    t.box = [x0 - 60, y0 - 60, x1 + 60, y1 + 60];
    return life;
}

function stillTree(t) {
    for (const j of t.joints) j.th = j.w = j.acc = j.wx = j.wy = 0;
    for (const q of t.prints) {
        q.th = q.w = 0;
        q.nod = 1;
    }
    moveTree(t, 0);
}

// Nothing may hang over words: prints that do are dropped, then twigs left bare at the tip.
function prune(t, page) {
    const free = (x0, y0, x1, y1) => (!t.zone || (x1 < t.zone[1] && x0 > t.zone[0])) && page.free(x0, y0, x1, y1);
    const printFits = (q) => {
        const s = q.size * (q.foot ? 1.9 : 1.05), m = q.foot ? 4 : s;
        const dx = q.foot ? Math.sin(q.a) * s : 0, dy = q.foot ? -Math.cos(q.a) * s : 0;
        return free(
            Math.min(q.x, q.x + dx) - m - 6, Math.min(q.y, q.y + dy) - m - 5,
            Math.max(q.x, q.x + dx) + m + 6, Math.max(q.y, q.y + dy) + m + 5,
        );
    };
    const jointFits = (id) => {
        const j = t.joints[id], x = j.x + Math.cos(j.a) * j.len, y = j.y + Math.sin(j.a) * j.len;
        return free(Math.min(x, j.x) - 7, Math.min(y, j.y) - 7, Math.max(x, j.x) + 7, Math.max(y, j.y) + 7);
    };
    t.prints = t.prints.filter(printFits);
    for (const c of t.chains) {
        if (c.from < 0) continue;
        const bad = c.ids.findIndex((id) => !jointFits(id));
        if (bad < 0) continue;
        const gone = new Set(c.ids.splice(bad));
        for (let more = true; more;) { // and whatever grew on it
            more = false;
            for (const d of t.chains) {
                if (!gone.has(d.from) || !d.ids.length) continue;
                d.ids.splice(0).forEach((id) => gone.add(id));
                more = true;
            }
        }
        t.prints = t.prints.filter((q) => !gone.has(q.j));
    }
    t.chains = t.chains.filter((c) => c.ids.length);
}

// One branch over the masthead and, where the margin is wide enough, one hanging down the right side.
function plant(page) {
    const trees = [], { W, frame, beside } = page, t = newTree();
    const put = (tree, zone) => {
        tree.zone = zone;
        stillTree(tree);
        prune(tree, page);
        stillTree(tree);
        trees.push(tree);
    };
    seed = 2027;
    if (beside) {
        // Left, a tree that stands below the window and grows up beside the text; right, a branch that leans in under the list.
        const { l, r, list, sky } = beside, vh = page.H, m = W - r;
        const grow = (pts, k, r0, r1, density, zone) => {
            const b = newTree();
            b.blooms = true;
            blossomLimb(b, pts, k, r0, r1, density);
            put(b, zone);
        };
        const left = [-999, l - 14], right = [r + 14, W + 999];
        if (l > 120 && sky < vh * .6) { // a low window has no room for it
            const k = clamp(l / 470, .6, 1.12), crown = Math.max(.27, sky / vh);
            const at = (x, y) => [l * x, vh * (1 - (1 - y) * (1 - crown) / .73)];
            grow([at(-.06, 1.05), at(.13, .9), at(.1, .77), at(.27, .66), at(.23, .54), at(.43, .44), at(.41, .34), at(.56, .27)], k, 12 * k, 2, 1, left);
            grow([at(-.08, .93), at(.2, .87), at(.38, .9), at(.56, .83), at(.74, .86)], k * .94, 6 * k, 1.8, 1, left);
        }
        const y = Math.min(vh - 92, Math.max(vh * .63, list + 118 * clamp(m / 470, .6, 1.12)));
        if (m > 120 && list < vh - 170) {
            const k = clamp(m / 470, .6, 1.12), at = (x, dy) => [W - m * x, y + dy * k];
            grow([at(-.06, -34), at(.14, 6), at(.27, -8), at(.44, 44), at(.58, 36), at(.76, 84)], k, 9 * k, 2, 1, right);
        }
        return trees;
    }
    if (frame) {
        const X = frame.r, Y = frame.y, m = W - X, k = clamp(W / 1700, .84, 1.12);
        blossomLimb(t, [
            [W + 34, Y + 12], [X + Math.min(m * .5, 96), Y - 4], [X + 6, Y + 26], [X - 74, Y + 40],
            [X - 150, Y + 34], [X - 226, Y + 52], [X - 290, Y + 42], [X - 346, Y + 58],
        ], k, 8.5 * k, 2.2, 1.15);
        if (m > 110) {
            const s = clamp(m / 262, .5, 1.1), b = newTree();
            blossomLimb(b, [
                [W + 30, Y + 150 * s], [X + m * .72, Y + 178 * s], [X + m * .58, Y + 258 * s],
                [X + m * .66, Y + 330 * s], [X + m * .42, Y + 408 * s], [X + m * .46, Y + 490 * s],
            ], clamp(s, .7, 1.1), 7 * s, 1.8, 1);
            put(b, [X + 2, W + 999]);
        }
    } else {
        const low = W < 640 ? 0 : 9; // hangs clear of the lattice; on a phone the buttons leave no room for that
        blossomLimb(t, [[W + 12, 6 + low], [W - 34, 20 + low], [W - 78, 15 + low], [W - 126, 26 + low]], .56, 4.2, 1.4, .8);
        t.joints.forEach((j) => { j.give *= 2.6; });
    }
    put(t);
    return trees;
}

/* ---------- petals ---------- */
function makePetal(small, whole = false) { // whole: a flower that fell in one piece
    const p = {
        flower: whole, sd: ran(0, 40), curl: ran(-1.1, 1.1), cup: ran(.3, 1.4), twist: ran(-.6, .6),
        x: 0, y: 0, z: 0, rx: ran(0, TAU), ry: ran(-1, 1), rz: ran(0, TAU),
        vx: 0, vy: 0, vz: 0, wx: 0, wy: 0, wz: 0,
        ph: ran(0, TAU), phv: ran(1.9, 3), grip: ran(.3, .8), al: 1, born: 0, state: 'air',
    };
    p.size = (whole ? ran(12, 14.5) : ran(13, 19.5)) * (small ? .84 : 1);
    p.fall = whole ? 128 : ran(74, 108);
    if (whole) {
        p.curl = ran(.2, .7);
        p.cup = ran(.6, 1.1);
        p.twist = 0;
        p.rx = ran(-.5, .5);
    }
    p.tumble = !whole && rnd() < .35 ? ran(2.2, 3.8) * (rnd() < .5 ? -1 : 1) : 0;
    return p;
}

const RIM = Array.from({ length: 20 }, (_, i) => (i / 20) * TAU);
function reach(p, rx, ry, rz) { // the shader's bending, outline only: how far a petal extends once turned
    const cx = Math.cos(rx), sx = Math.sin(rx), cy = Math.cos(ry), sy = Math.sin(ry), cz = Math.cos(rz), sz = Math.sin(rz);
    const c = p.curl || .001, u = p.cup || .001;
    let l = 9, r = -9, t = 9, b = -9;
    for (const a of RIM) {
        let x = Math.sin(a) * .95, y = Math.cos(a) * .95, z = .25;
        if (!p.flower) {
            const fx = Math.sin(a) * .44, fy = Math.cos(a) * .5, zx = (1 - Math.cos(u * fx)) / u;
            const x0 = Math.sin(u * fx) / u, z0 = (1 - Math.cos(c * fy)) / c + zx * Math.cos(c * fy), w = p.twist * fy;
            x = Math.cos(w) * x0 + Math.sin(w) * z0;
            y = Math.sin(c * fy) / c - zx * Math.sin(c * fy);
            z = -Math.sin(w) * x0 + Math.cos(w) * z0;
        }
        const y1 = cx * y - sx * z, z1 = sx * y + cx * z, x1 = cy * x + sy * z1;
        const px = cz * x1 - sz * y1, py = -(sz * x1 + cz * y1);
        l = Math.min(l, px);
        r = Math.max(r, px);
        t = Math.min(t, py);
        b = Math.max(b, py);
    }
    return { l: l * p.size, r: r * p.size, t: t * p.size, b: b * p.size };
}

const spring = (v, d, k, c, dt) => v + (d * k - v * c) * dt;
const nearTurn = (t, a) => t + Math.round((a - t) / TAU) * TAU;
// How many petals lie on a line when the page opens, and how many it can hold once the page has been left alone;
// the second is what makes the stillness visible.
const quota = (l) => clamp(l.w / 104, 1.2, 10) * l.weight;
const room = (l) => clamp(l.w / 15, 5, 46) * (.55 + .45 * l.weight);

/* ---------- the breeze on this page ---------- */
const RINGS = 4, SEGS = 40; // the mesh of one petal
const MAXP = 1600, FP = 18, MAXS = 2600, FS = 12, MAXV = 26000, FV = 6; // most of each kind, and floats in one

function begin() {
    const canvas = document.createElement('canvas');
    canvas.className = 'gio';
    canvas.setAttribute('aria-hidden', 'true');
    const gl = canvas.getContext('webgl2', {
        alpha: true, premultipliedAlpha: true, antialias: false, depth: true, powerPreference: 'low-power',
    });
    if (!gl) return;
    document.body.append(canvas);

    const petalData = new Float32Array(MAXP * FP), printData = new Float32Array(MAXS * FS), woodData = new Float32Array(MAXV * FV);
    const air = makeAir(), listening = new AbortController();
    let G = {}, block = null, inks = null, dark = false, ready = false, renew = false;
    let page = null, trees = [], petals = [];
    let progress = 0;
    let W = 0, H = 0, vh = 0, top = 0, pad = 0, dpr = 1, fine = 2, time = 0, sy = scrollY;
    const small = () => W < 640;
    const still = () => calm.matches || (page?.inside && root.getAttribute('data-read-motion') === 'off');
    // `value` turns true when the page moves and false once it has been quiet a moment.
    const scrolling = { value: false, y: scrollY, at: 0, timer: 0 };

    /* setting up the press */
    function compile() {
        for (const [name, vs, fs] of PROGRAMS) G[name] = { pr: program(gl, vs, fs) };
    }
    function link() {
        for (const [name] of PROGRAMS) G[name] = uniforms(gl, G[name].pr);
    }
    function buffers() {
        const mesh = [], index = [];
        for (let r = 0; r <= RINGS; r++) {
            for (let s = 0; s <= SEGS; s++) mesh.push(r / RINGS, (s / SEGS) * TAU - Math.PI);
        }
        for (let r = 0; r < RINGS; r++) {
            for (let s = 0; s < SEGS; s++) {
                const a = r * (SEGS + 1) + s, b = a + SEGS + 1;
                index.push(a, b, a + 1, a + 1, b, b + 1);
            }
        }
        G.count = index.length;
        const sheet = () => {
            const vao = gl.createVertexArray();
            gl.bindVertexArray(vao);
            return vao;
        };
        const buffer = (data, use = gl.STATIC_DRAW, target = gl.ARRAY_BUFFER) => {
            const b = gl.createBuffer();
            gl.bindBuffer(target, b);
            gl.bufferData(target, data, use);
            return b;
        };
        const attr = (i, n, stride, at, each) => {
            gl.enableVertexAttribArray(i);
            gl.vertexAttribPointer(i, n, gl.FLOAT, false, stride * 4, at * 4);
            if (each) gl.vertexAttribDivisor(i, 1);
        };
        G.petalVao = sheet();
        buffer(new Float32Array(mesh));
        attr(0, 2, 2, 0);
        buffer(new Uint16Array(index), gl.STATIC_DRAW, gl.ELEMENT_ARRAY_BUFFER);
        G.petalBuf = buffer(petalData.byteLength, gl.DYNAMIC_DRAW);
        for (let i = 0; i < 4; i++) attr(i + 1, 4, FP, i * 4, true);
        attr(5, 1, FP, 16, true);
        attr(6, 1, FP, 17, true);

        G.printVao = sheet();
        buffer(new Float32Array([0, 0, 1, 0, 0, 1, 1, 1]));
        attr(0, 2, 2, 0);
        G.printBuf = buffer(printData.byteLength, gl.DYNAMIC_DRAW);
        for (let i = 0; i < 3; i++) attr(i + 1, 4, FS, i * 4, true);

        G.woodVao = sheet();
        G.woodBuf = buffer(woodData.byteLength, gl.DYNAMIC_DRAW);
        attr(0, 4, FV, 0);
        attr(1, 2, FV, 4);
        gl.bindVertexArray(null);
    }
    function loadBlock() {
        G.block = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, G.block);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, block);
        gl.generateMipmap(gl.TEXTURE_2D);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAX_LEVEL, 4);
    }
    function rebuild() { // after the graphics card was lost
        renew = false;
        G = {};
        compile();
        link();
        buffers();
        loadBlock();
    }
    function mixInks() {
        dark = root.dataset.theme === 'dark';
        inks = Object.fromEntries(Object.entries(INKS[dark ? 'dark' : 'light']).map(([k, v]) => [k, rgb(v)]));
    }

    // The whole press is set up in small slices between frames, so the page never waits for it.
    const pause = (ms) => new Promise((r) => { setTimeout(r, ms); });
    const idle = () => new Promise((r) => {
        if (window.requestIdleCallback) requestIdleCallback(() => r(), { timeout: 250 });
        else setTimeout(r, 16);
    });
    async function warm() {
        const parallel = gl.getExtension('KHR_parallel_shader_compile');
        const compiling = () => PROGRAMS.some(([k]) => !gl.getProgramParameter(G[k].pr, parallel.COMPLETION_STATUS_KHR));
        mixInks();
        compile();
        await idle();
        if (parallel) for (let i = 0; i < 150 && compiling(); i++) await pause(20);
        const jobs = [
            link,
            buffers,
            () => { block = cutBlock(); },
            loadBlock,
            () => { page = readPage(); },
            () => { size(); trees = plant(page); },
            scatter,
            hang,
            () => { if (still()) openUp(0); anchor(); draw(); },
        ];
        for (const job of jobs) {
            job();
            await idle();
        }
        ready = true;
        if (renew && !gl.isContextLost()) {
            rebuild();
            draw();
        }
        canvas.classList.add('is-san');
        if (still()) return;
        await pause(260);
        if (sy < vh && !page.beside) { // the first breeze, from the branch across the page
            air.all(-.26, .04, 1);
            shedWait = .3;
        }
        wake();
    }

    function size() {
        W = page.W;
        vh = innerHeight;
        pad = page.inside ? 0 : Math.round(vh * (small() ? .34 : .2));
        canvas.classList.toggle('is-ben', !!page.beside);
        if (page.beside) {
            sy = 0;
            canvas.style.setProperty('--tt-l', `${Math.round(page.beside.l)}px`);
            canvas.style.setProperty('--tt-r', `${Math.round(page.beside.r)}px`);
        } else sy = scrollY;
        H = Math.min(page.H, vh + pad * 2);
        dpr = Math.min(fine, 1.5, devicePixelRatio || 1, Math.sqrt(5e6 / (W * H)));
        const w = Math.round(W * dpr), h = Math.round(H * dpr);
        if (canvas.width !== w) canvas.width = w; // setting it wipes the picture, even to the same number
        if (canvas.height !== h) canvas.height = h;
        canvas.style.width = `${W}px`;
        canvas.style.height = `${H}px`;
        air.size(W, vh);
        anchor(true);
    }
    // The canvas belongs to the page and scrolls with it; it only moves on when the reader nears its end.
    function anchor(force) {
        const end = Math.max(0, page.H - H), y = clamp(sy - pad, 0, end), edge = y === 0 || y === end;
        if (!force && (edge ? y === top : Math.abs(y - top) < pad * .55)) return false;
        top = Math.round(y);
        canvas.style.transform = `translateY(${top}px)`;
        return true;
    }

    /* petals on the lines */
    function seat(p, l, x, tries, spread) { // a place and a pose on this line, or null
        for (let i = 0; i < tries; i++) {
            const T = p.flower
                ? { rx: ran(-.7, -.1), ry: ran(-.45, .45), rz: ran(-1, 1) }
                : {
                    rx: rnd() < .3 ? ran(-.4, .4) : ran(.6, 1.1) * (rnd() < .6 ? -1 : 1),
                    ry: ran(-.6, .6),
                    rz: ran(-Math.PI, Math.PI),
                };
            const g = reach(p, T.rx, T.ry, T.rz), half = (g.r - g.l) / 2;
            const tx = clamp(x + bell() * spread * (1 + i * .35), l.x - g.l * .75, l.x + l.w - g.r * .75);
            if (p.flower && l.rest.some((q) => q.flower && Math.abs(q.T.x - tx) < 58)) continue;
            let lift = 0; // lying on the petals already there
            for (const q of l.rest) {
                const d = Math.abs(q.T.x - tx) / (half + q.half);
                if (d < .8) lift = Math.max(lift, (1 - d) * (q.lift + q.tall * .42));
            }
            if (lift > (p.flower ? 3 : p.goal ? 21 : 8)) continue;
            const ty = l.y - g.b - lift + ran(.5, 2.2);
            if (!page.free(tx + g.l - 6, ty + g.t - 2, tx + g.r + 6, l.y - 1.5)) continue;
            p.half = half;
            p.tall = g.b - g.t;
            p.lift = lift;
            return Object.assign(T, { x: tx, y: ty, z: 1.3 + lift * .35 });
        }
        return null;
    }
    const sit = (p, l, T) => {
        p.T = T;
        p.ledge = l;
        l.rest.push(p);
    };
    const leave = (p) => {
        if (!p.ledge) return;
        const i = p.ledge.rest.indexOf(p);
        if (i >= 0) p.ledge.rest.splice(i, 1);
        p.ledge.shut = 0;
        p.ledge = null;
    };
    function scatter() { // the petals that are there when the page opens
        seed = 27;
        petals = [];
        page.ledges.forEach((l) => { l.rest = []; });
        for (const l of page.ledges) {
            const n = Math.round(quota(l) * ran(.65, 1.1)), end = rnd() < .5;
            const heaps = [
                l.x + l.w * (end ? ran(.86, .97) : ran(.03, .14)),
                l.x + l.w * (end ? ran(.05, .3) : ran(.7, .95)),
            ];
            for (let i = 0; i < n; i++) {
                const p = makePetal(small(), i % 9 === 3), stray = rnd() < .25;
                const x = stray ? ran(l.x, l.x + l.w) : heaps[+(l.w > 330 && rnd() < .42)];
                const T = seat(p, l, x, 14, stray ? 60 : 46);
                if (!T) continue;
                sit(p, l, T);
                Object.assign(p, T, { state: 'rest', born: 1 });
                petals.push(p);
            }
        }
    }

    /* petals in the air */
    const flying = () => petals.reduce((n, p) => n + (p.state === 'air'), 0);
    const cap = () => (small() ? 9 : 18);
    const inSight = (t) => t.box[3] > sy && t.box[1] < sy + vh;
    let shedWait = 0, driftWait = 0, fillWait = 0, lull = 0, rush = 0, rushY = 1;

    function shed(t) { // one petal leaves an open flower of this branch
        const open = t.prints.filter((q) => q.open && (q.bl ?? 1) === 1 && q.y > sy - 20 && q.y < sy + vh * .9 && q.x > 0 && q.x < W);
        if (!open.length || petals.length > 700) return false;
        const q = pick(open), p = makePetal(small()), [wx, wy] = air.at(q.x, q.y - sy);
        petals.push(Object.assign(p, { x: q.x, y: q.y, z: 10, vx: wx * 200, vy: 12 + wy * 60 }));
        return true;
    }
    function drift() { // the branch is above the screen: its petal comes down from there
        const p = makePetal(small());
        petals.push(Object.assign(p, { x: W * ran(.12, 1), y: sy - 16, z: 26, vx: air.gx * 160, vy: 50 }));
    }
    function driftWhileScrolling() {
        if (page.inside || !scrolling.value || driftWait > 0 || Math.abs(air.gy) <= .12) return;
        driftWait = ran(.5, .9);
        const lines = page.ledges.filter((l) => l.y > sy && l.y < sy + vh);
        const lying = lines.reduce((n, l) => n + l.rest.length, 0), enough = lines.reduce((n, l) => n + quota(l), 0) * 1.15;
        if (flying() >= cap() * .6 || lying >= enough) return;
        const near = trees.filter(inSight);
        if (!(near.length && shed(pick(near)))) drift();
    }
    // Left alone, the page slowly fills: a petal sets out for a line that still has room.
    function gather(dt) { // true while there is still something to fall
        if (page.inside) return false;
        const rested = (performance.now() - scrolling.at) / 1000;
        if (rested < .7) return true;
        fillWait -= dt;
        if (fillWait > 0) return true;
        fillWait = ran(.1, .3) * (small() ? 1.7 : 1);
        const up = petals.filter((p) => p.state === 'air' && p.goal);
        if (up.length >= (small() ? 16 : 34)) return true;

        const list = [];
        let sum = 0;
        for (const l of page.ledges) {
            if (l.y <= sy + 50 || l.y >= sy + vh - 6) continue;
            const coming = up.reduce((n, p) => n + (p.goal === l), 0);
            const want = room(l) - l.rest.length - coming - (l.shut || 0);
            if (want < 1) continue;
            list.push([l, want]);
            sum += want;
        }
        if (!list.length) {
            fillWait = 0;
            return up.length > 0;
        }
        let k = rnd() * sum, l = list[0][0];
        for (const [m, want] of list) {
            l = m;
            k -= want;
            if (k <= 0) break;
        }
        const x = l.rest.length && rnd() < .62 ? pick(l.rest).T.x + bell() * 44 : ran(l.x + 6, l.x + l.w - 6);
        const gx = clamp(x, l.x + 4, l.x + l.w - 4), p = makePetal(small());
        p.goal = l;
        p.gx0 = gx;
        p.fall = ran(96, 138);
        const from = flowerAbove(l, gx);
        Object.assign(p, from
            ? { x: from.x, y: from.y, z: 10, vx: 0, vy: 14 }
            : { x: clamp(gx + ran(-120, 120), 8, W - 8), y: sy - 18, z: 24, vx: 0, vy: 60 });
        petals.push(p);
        return true;
    }
    function flowerAbove(l, gx) {
        let from = null;
        for (const t of trees) {
            if (t.box[3] <= sy) continue;
            const q = t.prints.filter((e) => e.open && e.y > sy && e.y < l.y - 40 && e.x < W && Math.abs(e.x - gx) < (l.y - e.y) * .95);
            if (q.length && (!from || rnd() < .5)) from = pick(q);
        }
        return from;
    }

    /* The hanging couplets feel the same air as the branches. They swing from the rod, a little, and stop. */
    let hung = [];
    const place = (el) => ({ x: el.offsetLeft + el.offsetWidth / 2, y: el.offsetTop, g: el.offsetWidth < 80 ? 2.4 : 5.2 });
    const settle = (h) => {
        if (!h.live) return;
        h.live = false;
        h.th = h.w = h.wx = 0;
        h.el.style.transform = '';
    };
    function hang() {
        hung.forEach(settle);
        hung = [...document.querySelectorAll('.tt-lien')].map((el, i) => (
            { el, ...place(el), f: TAU * (.62 + .07 * (i % 3)), th: 0, w: 0, wx: 0, live: false }
        ));
    }
    function swing(dt) {
        if (hung.length && !hung[0].el.isConnected) hang();
        let busy = false;
        for (const h of hung) {
            if (h.y > sy + vh + 60 || h.y < sy - 300) {
                settle(h);
                continue;
            }
            const w = air.at(h.x, h.y + 120 - sy)[0] + (h.x < W / 2 ? -1 : 1) * rush * .5;
            h.wx += (w / (1 + .7 * Math.abs(w)) - h.wx) * (1 - Math.exp(-dt * 6));
            h.w += (-h.f * h.f * (h.th + h.wx * h.g) - 2 * .3 * h.f * h.w) * dt;
            h.th += h.w * dt; // degrees; the foot goes with the wind
            if (Math.abs(h.th) + Math.abs(h.w) * .3 + Math.abs(h.wx) * 5 < .03) {
                settle(h);
                continue;
            }
            h.live = busy = true;
        }
        return busy;
    }
    const showHung = () => {
        for (const h of hung) if (h.live) h.el.style.transform = `rotate(${h.th.toFixed(3)}deg)`;
    };

    /* one step of time; each part returns true while it still moves */
    function step(dt) {
        time += dt;
        rush = rush > .04 ? rush * Math.exp(-dt / .3) : 0;
        const windy = !air.still || rush > 0;
        air.step(dt);
        let busy = !air.still || rush > 0;
        busy = swing(dt) || busy;
        if (!windy || air.gx * air.gx + air.gy * air.gy < .02) busy = gather(dt) || busy;
        lull = windy ? 0 : lull + dt;
        busy = stepTrees(dt, windy) || busy;
        busy = openUp(dt) || busy;
        driftWhileScrolling();
        return stepPetals(dt, windy) || busy;
    }

    function stepTrees(dt, windy) {
        let busy = false;
        shedWait -= dt;
        driftWait -= dt;
        for (const t of trees) {
            if (t.box[3] < top - 40 || t.box[1] > top + H + 40) {
                if (t.live) stillTree(t);
                t.live = false;
                continue;
            }
            if (!windy && !t.live) continue;
            t.live = moveTree(t, dt, air, sy, time) > .006;
            busy = busy || t.live;
            if (shedWait > 0 || !inSight(t) || flying() >= cap() || (page.inside && !page.beside)) continue;
            const [wx, wy] = air.at((t.box[0] + t.box[2]) / 2, (t.box[1] + t.box[3]) / 2 - sy), m = Math.hypot(wx, wy);
            if (m > .1 && shed(t)) shedWait = (m > .9 ? ran(.09, .2) : ran(.5, 1.1)) * (page.beside ? 3 : 1);
        }
        return busy;
    }

    // Beside an article the buds open as it is read, and stay open.
    // A fifth stays in bud: at Tết the buds still to open are the luck still to come.
    const OPENING = .9;
    const openNow = (q) => q.when !== undefined && q.when <= .15 + progress * .67;
    /** A branch drawn again, as after a resize, keeps the flowers it had. */
    function keepOpen() {
        if (!progress) return;
        for (const t of trees) for (const q of t.prints) if (openNow(q)) q.bl = 1;
    }
    function openUp(dt) {
        if (!page.end) return false;
        const far = scrollY / page.end;
        progress = dt ? Math.max(progress, clamp(far)) : 1;
        let busy = false;
        for (const t of trees) {
            for (const q of t.prints) {
                if (q.bl === 1 || !openNow(q)) continue;
                q.bl = dt ? Math.min(1, q.bl + dt / OPENING) : 1;
                busy = true;
            }
        }
        return busy;
    }

    function stepPetals(dt, windy) {
        const late = lull > 1.5; // once the air is quiet, what still floats finds a place
        const full = flying() >= 260;
        let busy = false;
        for (let i = petals.length - 1; i >= 0; i--) {
            const p = petals[i];
            if (p.state === 'rest' && (!windy || p.y < sy - 20 || p.y > sy + vh + 20)) continue;
            let [wx, wy] = air.at(p.x, p.y - sy);
            if (rush) {
                const c = (p.x - W / 2) / (W / 2);
                wx += (c < 0 ? -1 : 1) * rush * (.85 + .4 * Math.abs(c));
                wy += rushY * rush * .3;
            }
            const m = Math.hypot(wx, wy);
            if (p.state === 'rest') {
                if (m < p.grip * (p.flower ? 1.35 : 1) || full) continue;
                leave(p);
                Object.assign(p, { state: 'air', z: 4, vx: wx * 90, vy: -24 - Math.min(m, 1.4) * 60, ph: ran(0, TAU) });
            }
            busy = true;
            p.born = Math.min(1, p.born + dt / .32);
            const solid = p.state === 'air' && page.words(p.x, p.y) ? .26 : 1;
            p.al += (solid - p.al) * (1 - Math.exp(-dt * 9));
            if (p.state === 'land') {
                touchDown(p, dt);
                continue;
            }
            const was = p.y;
            fly(p, dt, wx, wy, m, late);
            if (p.x < -70 || p.x > W + 70 || p.y > top + H + 60 || p.y > sy + vh + 50 || p.y < top - 260) petals.splice(i, 1);
            else if (p.vy > 0 && !p.gone) findLine(p, was, m, late);
        }
        return busy;
    }

    function touchDown(p, dt) { // it touches down and settles, once, without a tremble
        const T = p.T, k = 30, c = 10.6;
        p.t += dt;
        p.vx = spring(p.vx, T.x - p.x, k, c, dt);
        p.vy = spring(p.vy, T.y - p.y, k, c, dt);
        p.vz = spring(p.vz, T.z - p.z, k, 11, dt);
        p.wx = spring(p.wx, T.rx - p.rx, k, c, dt);
        p.wy = spring(p.wy, T.ry - p.ry, k, c, dt);
        p.wz = spring(p.wz, T.rz - p.rz, k, c, dt);
        move(p, dt);
        if (p.y > T.y + 1) {
            p.y = T.y + 1;
            p.vy *= -.25;
        }
        const speed = Math.abs(p.vx) + Math.abs(p.vy) + (Math.abs(p.wx) + Math.abs(p.wy) + Math.abs(p.wz)) * p.size;
        if (p.t <= .5 || speed >= 2.2 || Math.abs(T.x - p.x) + Math.abs(T.y - p.y) >= .3 || p.al <= .98) return;
        Object.assign(T, { rx: p.rx, ry: p.ry, rz: p.rz });
        Object.assign(p, { state: 'rest', al: 1, born: 1, x: T.x, y: T.y, vx: 0, vy: 0, vz: 0, wx: 0, wy: 0, wz: 0, grip: ran(.3, .8) });
    }
    function move(p, dt) {
        p.x += p.vx * dt;
        p.y += p.vy * dt;
        p.z += p.vz * dt;
        p.rx += p.wx * dt;
        p.ry += p.wy * dt;
        p.rz += p.wz * dt;
    }

    // In the air it swings from side to side, slowest at the end of each swing, and the wind takes it along.
    function fly(p, dt, wx, wy, m, late) {
        if (m > .95) { // a real gust takes it for good: it keeps that speed and leaves the screen
            p.gone = Math.min(1700, Math.max(p.gone || 0, 420 + m * 560));
            p.gx = wx / m;
            p.gy = wy / m;
        }
        const g = p.gone || 0, h = (p.flower ? .35 : 1) * (g ? .25 : 1 - .6 * clamp(m)), f = 1 - Math.exp(-dt * (g ? 4.6 : 2.6));
        p.ph += p.phv * dt;
        const pull = p.goal ? clamp((p.gx0 - p.x) * 1.2, -88, 88) : 0;
        const hurry = late && !p.goal ? 1 + Math.min(1, (lull - 1.2) * .35) : 1;
        const fall = p.fall * hurry * (.68 + .34 * Math.cos(p.ph * 2) * h) * (g ? .3 : 1);
        p.vx += (Math.cos(p.ph) * 78 * h + (g ? p.gx * g : wx * 620 + pull) - p.vx) * f;
        p.vy += (fall + (g ? p.gy * g : wy * 460 - m * 40) - p.vy) * f;
        p.x += p.vx * dt;
        p.y += p.vy * dt;
        p.z += (mix(9, 40, clamp(m * 1.4 + .35)) - p.z) * dt * 1.6;
        if (p.flower) {
            p.rx += .7 * Math.cos(p.ph) * dt;
            p.ry += .6 * Math.sin(p.ph * .8) * dt;
            p.rz += (p.vx * .006 + .4 * Math.cos(p.ph * .5)) * dt;
            return;
        }
        p.wx = p.tumble || 1.9 * Math.cos(p.ph + .6);
        p.wy = 1.5 * Math.cos(p.ph);
        p.wz = clamp(p.vx * .007, -5, 5) + .5 * Math.sin(p.ph * .5);
        p.rx += p.wx * dt;
        p.ry += p.wy * dt;
        p.rz += p.wz * dt;
    }

    function findLine(p, was, m, late) { // did it just come down to a line it can lie on?
        if (m > .5) return;
        for (const l of page.ledges) {
            if (l.y < was + 24 || l.y >= p.y + 24 || p.x < l.x - 4 || p.x > l.x + l.w + 4) continue;
            if (p.goal ? l !== p.goal : !late && l.rest.length > quota(l) * 1.5 + 2) continue;
            const T = seat(p, l, p.x + p.vx * .12, late ? 14 : 9, late ? 26 : 12);
            if (!T) {
                if (p.goal) l.shut = (l.shut || 0) + 1;
                p.goal = null;
                continue;
            }
            sit(p, l, T);
            Object.assign(p, { goal: null, state: 'land', t: 0 });
            Object.assign(T, { rx: nearTurn(T.rx, p.rx), ry: nearTurn(T.ry, p.ry), rz: nearTurn(T.rz, p.rz) });
            return;
        }
    }

    /* printing */
    let nP = 0, nS = 0, nV = 0;
    const pts = [];
    function ribbon(t, c) { // one limb as a strip: points through its joints, square to the way it runs
        const J = t.joints, first = J[c.ids[0]], end = J[c.ids[c.ids.length - 1]];
        pts.length = 0;
        if (c.from >= 0) { // start a little inside the limb it grows from
            const f = J[c.from];
            pts.push([first.x - Math.cos(f.a) * f.r * .6, first.y - Math.sin(f.a) * f.r * .6, first.r * 1.12]);
        }
        for (const id of c.ids) pts.push([J[id].x, J[id].y, J[id].r]);
        pts.push([end.x + Math.cos(end.a) * end.len, end.y + Math.sin(end.a) * end.len, .6]);

        const n = pts.length, turn = .26, S = 4; // turn: how softly it goes round a corner
        let along = c.seed, fresh = true;
        const put = (x, y, nx, ny, r) => {
            if (nV + 4 > MAXV) return;
            const h = r + 1, side = nx * .45 + ny * .9 > 0 ? 1 : -1;
            const vertex = (s) => {
                const o = nV++ * FV;
                woodData[o] = x + nx * h * s;
                woodData[o + 1] = y + ny * h * s;
                woodData[o + 2] = h * s;
                woodData[o + 3] = along;
                woodData[o + 4] = r;
                woodData[o + 5] = side;
            };
            const again = () => {
                const o = nV++ * FV;
                woodData.copyWithin(o, o - FV, o);
            };
            const join = fresh && nV; // all limbs are one strip; empty triangles lead from one to the next
            if (join) again();
            vertex(1);
            if (join) again();
            vertex(-1);
            fresh = false;
        };
        for (let i = 0; i < n - 1; i++) {
            const a = pts[Math.max(0, i - 1)], b = pts[i], d = pts[i + 1], g = pts[Math.min(n - 1, i + 2)];
            const lx = d[0] - b[0], ly = d[1] - b[1], l = Math.hypot(lx, ly);
            if (l < .5) continue;
            const m0x = mix(lx, d[0] - a[0], turn), m0y = mix(ly, d[1] - a[1], turn);
            const m1x = mix(lx, g[0] - b[0], turn), m1y = mix(ly, g[1] - b[1], turn);
            for (let s = i ? 1 : 0; s <= S; s++) {
                const u = s / S, u2 = u * u, u3 = u2 * u;
                const h0 = 2 * u3 - 3 * u2 + 1, h1 = u3 - 2 * u2 + u, h2 = -2 * u3 + 3 * u2, h3 = u3 - u2;
                const q0 = 6 * u2 - 6 * u, q1 = 3 * u2 - 4 * u + 1, q3 = 3 * u2 - 2 * u;
                const x = h0 * b[0] + h1 * m0x + h2 * d[0] + h3 * m1x, y = h0 * b[1] + h1 * m0y + h2 * d[1] + h3 * m1y;
                const dx = q0 * b[0] + q1 * m0x - q0 * d[0] + q3 * m1x, dy = q0 * b[1] + q1 * m0y - q0 * d[1] + q3 * m1y;
                const w = Math.hypot(dx, dy) || 1;
                const knot = b[2] < 2.4 ? 1 : 1 + .2 * Math.pow(Math.abs(u - .5) * 2, 6) + .07 * Math.sin(c.seed + i * 5.3 + u * 7);
                put(x, y, -dy / w, dx / w, mix(b[2], d[2], u) * knot);
                along += l / S;
            }
        }
    }

    function printOut(q) {
        if (nS >= MAXS) return;
        let size = q.size, turn = 0;
        if (q.when !== undefined) { // a flower on its way out of the bud
            if (!q.bl) return;
            const go = 1 - (1 - q.bl) ** 3;
            size *= .2 + .8 * go;
            turn = (go - 1) * .8;
        } else if (q.into?.bl) {
            size *= 1 - q.into.bl * 2.2;
            if (size <= 1) return;
        }
        const ink = inks[q.ink], o = nS++ * FS;
        printData[o] = q.x;
        printData[o + 1] = q.y;
        printData[o + 2] = q.a + turn;
        printData[o + 3] = size;
        printData[o + 4] = q.cell;
        printData[o + 5] = q.foot;
        printData[o + 6] = q.nod;
        printData[o + 7] = q.mirror;
        printData[o + 8] = ink[0];
        printData[o + 9] = ink[1];
        printData[o + 10] = ink[2];
        printData[o + 11] = q.ink !== 'mai' ? 3 : q.foot ? 2 : 1;
    }

    function petalOut(p) {
        const grow = 1 - (1 - p.born) ** 3, al = p.al * Math.min(1, p.born * 1.6);
        const put = (kind, size, ink, az, shadow, sd, curl = p.curl, cup = p.cup) => {
            if (nP >= MAXP) return;
            petalData.set([
                p.x, p.y, p.z, size * (.6 + .4 * grow), p.rx, p.ry, p.rz, kind, curl, cup, p.twist, sd,
                ink[0], ink[1], ink[2], shadow, az, al,
            ], nP++ * FP);
        };
        if (!p.flower) {
            put(PETAL, p.size, inks.shade, -1, 1, p.sd);
            put(PETAL, p.size, inks.mai, -1, 0, p.sd);
            return;
        }
        for (const shadow of [1, 0]) {
            for (let i = 0; i < 5; i++) {
                const big = p.size * (1 + .06 * Math.sin(i * 2.4 + p.sd)), az = (i / 5) * TAU + .12 * Math.sin(i * 3.7 + p.sd) + .001;
                put(PETAL, big, shadow ? inks.shade : inks.mai, az, shadow, p.sd + i * 1.7);
            }
        }
        put(STAMEN, p.size, inks.line, -1, 0, p.sd, 0, -.9);
    }

    function use({ pr, u }, layers, colours) {
        gl.useProgram(pr);
        gl.uniform4f(u.view, W, H, top, layers);
        for (const [name, ink] of Object.entries(colours)) gl.uniform3fv(u[name], ink);
    }
    function send(vao, buf, data, length) {
        gl.bindVertexArray(vao);
        gl.bindBuffer(gl.ARRAY_BUFFER, buf);
        gl.bufferSubData(gl.ARRAY_BUFFER, 0, data, 0, length);
    }
    function collect() {
        nP = nS = nV = 0;
        for (const t of trees) {
            if (t.box[3] < top - 20 || t.box[1] > top + H + 20) continue;
            for (let i = t.chains.length - 1; i >= 0; i--) ribbon(t, t.chains[i]);
            for (const q of t.prints) if (!q.open) printOut(q);
            for (const q of t.prints) if (q.open) printOut(q);
        }
        const seen = petals.filter((p) => p.y > top - 50 && p.y < top + H + 50);
        for (const p of seen) if (p.state === 'rest') petalOut(p);
        for (const p of seen) if (p.state !== 'rest') petalOut(p);
    }
    function draw() {
        if (gl.isContextLost()) return;
        collect();
        gl.viewport(0, 0, canvas.width, canvas.height);
        gl.clearColor(0, 0, 0, 0);
        gl.clearDepth(1);
        gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        gl.disable(gl.DEPTH_TEST);
        if (nV) { // the colour plate first, a little out of register, then the line plate
            const { u } = G.wood;
            use(G.wood, 1, { line: inks.line, body: inks.wood });
            send(G.woodVao, G.woodBuf, woodData, nV * FV);
            gl.uniform1f(u.flatPlate, 1);
            gl.uniform2f(u.plate, 2.2, 1.4);
            gl.drawArrays(gl.TRIANGLE_STRIP, 0, nV);
            gl.uniform1f(u.flatPlate, 0);
            gl.uniform2f(u.plate, 0, 0);
            gl.drawArrays(gl.TRIANGLE_STRIP, 0, nV);
        }
        if (nS) {
            use(G.print, 1, { paper: inks.paper, maiLine: inks.maiLine, heart: inks.heart, budLine: inks.budLine });
            gl.uniform2f(G.print.u.plate, 1.7, 1.1);
            gl.bindTexture(gl.TEXTURE_2D, G.block);
            send(G.printVao, G.printBuf, printData, nS * FS);
            gl.drawArraysInstanced(gl.TRIANGLE_STRIP, 0, 4, nS);
        }
        if (nP) {
            gl.enable(gl.DEPTH_TEST);
            gl.depthFunc(gl.LESS);
            use(G.petal, nP + 1, { line: inks.maiLine, heart: inks.heart, paper: inks.cream });
            gl.uniform1f(G.petal.u.dark, dark ? 1 : 0);
            send(G.petalVao, G.petalBuf, petalData, nP * FP);
            gl.drawElementsInstanced(gl.TRIANGLES, G.count, gl.UNSIGNED_SHORT, 0, nP);
        }
    }

    /* the loop, which sleeps */
    let raf = 0, last = 0, lastBeat = 0, held = 0, hz = 8, slow = 0, coarse = false;
    function tick(now) {
        raf = 0;
        const beat = lastBeat ? now - lastBeat : 0;
        lastBeat = now;
        // the screen's own beat: a missed frame must not change it
        if (beat > 2 && beat < 40) hz += (beat - hz) * (beat < hz ? .25 : .003);
        // One beat, always the same: every frame up to 165 Hz, every second one at 240.
        // An uneven beat is what the eye reads as a stutter.
        if (last && ++held < Math.max(1, Math.round(7.2 / hz)) && now - last < 12) {
            raf = requestAnimationFrame(tick);
            return;
        }
        const even = hz * Math.max(1, held) / 1000, real = (now - last) / 1000;
        const gap = !last ? even || .016 : Math.abs(real - even) < even * .45 ? even : real;
        last = now;
        held = 0;

        let busy = blow(Math.min(.05, gap));
        const span = Math.min(.1, gap), n = Math.max(1, Math.ceil(span / .018));
        for (let i = 0; i < n; i++) busy = step(span / n) || busy;
        draw();
        showHung();

        slow = gap > .028 ? slow + 1 : Math.max(0, slow - 1);
        if (slow > 60 && dpr > 1) coarse = true;
        if (busy || scrolling.value) {
            raf = requestAnimationFrame(tick);
            return;
        }
        last = lastBeat = 0;
        if (coarse) { // it was heavy for this machine: fewer pixels from now on, changed while nothing moves
            coarse = false;
            slow = 0;
            fine = 1;
            size();
            draw();
        }
    }
    function wake() {
        if (!ready || raf || document.hidden) return;
        if (still()) {
            openUp(0);
            draw();
            return;
        }
        if (!hung.length) hang();
        raf = requestAnimationFrame(tick);
    }
    function stop() {
        cancelAnimationFrame(raf);
        raf = last = lastBeat = slow = 0;
    }

    /* the hand */
    // Read once a frame, not once an event, so the wind has no steps in it.
    // Slow hand: a light air. A flick across the page: a gust that carries petals off the screen.
    let hx = 0, hy = 0, ht = 0, px = 0, py = 0, hv = 0, moved = false;
    function hand(x, y) {
        const now = performance.now(), gap = now - ht;
        ht = now;
        hx = x;
        hy = y;
        if (still()) return;
        if (gap > 120) {
            px = x;
            py = y;
            hv = 0;
            return;
        }
        if (!raf && Math.hypot(x - px, y - py) < 14) return;
        moved = true;
        wake();
    }
    function blow(dt) {
        const dx = hx - px, dy = hy - py, d = Math.hypot(dx, dy);
        hv += (d / dt - hv) * (1 - Math.exp(-dt / .045));
        if (!moved || d < .5) {
            moved = false;
            return false;
        }
        const scale = clamp(W / 1500, .36, 1), f = clamp((hv / scale - 70) / 3300);
        const s = f > 0 ? (.1 + 2.1 * Math.pow(f, 1.15)) / d : 0;
        if (s) air.push(px, py, hx, hy, dx * s, dy * s, dt);
        px = hx;
        py = hy;
        moved = false;
        return s > 0;
    }

    /* the turning page; the air comes down from above and parts to both sides */
    function turnPage() {
        const y = scrollY, now = performance.now(), dy = y - scrolling.y, gap = clamp(now - scrolling.at, 8, 60);
        sy = page?.beside ? 0 : y;
        if (!ready || still()) scrolling.y = y; // no gust later for a scroll that passed unseen
        if (!ready) return;
        const shifted = anchor();
        if (Math.abs(dy) < 1 || still()) {
            if (shifted) draw();
            return; // steps under a pixel add up until they count
        }
        scrolling.y = y;
        scrolling.at = now;
        if (page.inside && !page.beside && y > page.H) return; // the one sprig is out of sight
        scrolling.value = true;
        clearTimeout(scrolling.timer);
        scrolling.timer = setTimeout(() => { scrolling.value = false; }, 180);
        const speed = Math.abs(dy) / gap * 1000, f = clamp(speed / 3600) * Math.sign(dy);
        rushY = Math.sign(dy);
        if (Math.abs(dy) >= 2) rush = Math.max(rush, clamp(.42 + speed / 1700, 0, 1.6));
        air.all(-.16 * f, f * .4, .12);
        wake();
    }

    /* the page changed under us */
    function start(next) {
        page = next;
        size();
        trees = plant(page);
        keepOpen();
        scatter();
        hang();
        wake();
    }
    function measure() { // petals go along with the line they lie on
        if (!ready) return;
        const next = readPage(), before = new Map(page.ledges.map((l) => [l.el, l]));
        const unmoved = (l) => {
            const o = before.get(l.el);
            return o && Math.abs(o.y - l.y) < .5 && Math.abs(o.x - l.x) < .5;
        };
        if (next.W !== page.W) {
            stop();
            start(next);
            return;
        }
        if (!page.inside && Math.abs(next.H - page.H) < 1 && next.ledges.length === page.ledges.length && next.ledges.every(unmoved)) return;
        for (const l of next.ledges) {
            const o = before.get(l.el);
            if (!o) continue;
            before.delete(l.el);
            l.rest = o.rest;
            const dx = l.x - o.x, dy = l.y - o.y;
            for (const p of l.rest) {
                p.ledge = l;
                p.T.x += dx;
                p.T.y += dy;
                p.x += dx;
                p.y += dy;
            }
        }
        const lost = new Set([...before.values()].flatMap((l) => l.rest));
        petals = petals.filter((p) => !lost.has(p));
        for (const p of petals) if (p.goal) p.goal = next.ledges.find((l) => l.el === p.goal.el) || null;
        const replant = next.site !== page.site;
        page = next;
        size();
        if (replant) {
            trees = plant(page);
            keepOpen();
        }
        hung.forEach((h) => Object.assign(h, place(h.el)));
        if (raf) draw();
        wake();
    }
    // Reading the page costs a layout, so it waits until the page has stopped growing and the reader has stopped scrolling.
    let shape = '', measureTimer = 0;
    function measureSoon() {
        clearTimeout(measureTimer);
        measureTimer = setTimeout(() => {
            if (scrolling.value) measureSoon();
            else idle().then(measure);
        }, 180);
    }
    const kept = document.querySelector('.hoc-side-book'); // grows as words are kept, not always the page with it
    const sizeWatch = new ResizeObserver(() => {
        const now = `${root.clientWidth}|${document.body.offsetHeight}|${kept?.offsetHeight}`;
        if (now === shape) return;
        const first = !shape;
        shape = now;
        if (!first) measureSoon();
    });
    const themeWatch = new MutationObserver((changes) => {
        mixInks();
        if (!ready) return;
        if (page.inside && changes.some((c) => c.attributeName === 'data-read-motion')) { // the reader's own switch for motion
            stop();
            start(readPage());
            return;
        }
        if (!raf) draw();
        wake();
    });

    function quit() { // no usable graphics: leave the page as if we had never come
        ready = false;
        stop();
        listening.abort();
        sizeWatch.disconnect();
        themeWatch.disconnect();
        clearTimeout(measureTimer);
        hung.forEach(settle);
        canvas.remove();
    }

    const on = (target, name, run) => target.addEventListener(name, run, { passive: true, signal: listening.signal });
    on(window, 'pointermove', (e) => { if (e.pointerType !== 'touch') hand(e.clientX, e.clientY); });
    on(window, 'touchstart', () => { ht = -999; });
    on(window, 'touchmove', (e) => { if (e.touches[0]) hand(e.touches[0].clientX, e.touches[0].clientY); });
    on(window, 'scroll', turnPage);
    on(window, 'resize', () => { if (page?.inside) measureSoon(); });
    on(document, 'visibilitychange', () => { if (document.hidden) stop(); else wake(); });
    on(calm, 'change', () => {
        if (!ready) return;
        stop();
        start(readPage());
    });
    canvas.addEventListener('webglcontextlost', (e) => { // not passive: preventDefault asks for it back
        e.preventDefault();
        renew = true;
        stop();
    }, { signal: listening.signal });
    on(canvas, 'webglcontextrestored', () => {
        if (!ready) return; // the set-up sees to it
        try {
            rebuild();
        } catch {
            quit();
            return;
        }
        wake();
    });
    sizeWatch.observe(document.body);
    if (kept) sizeWatch.observe(kept);
    themeWatch.observe(root, { attributes: true, attributeFilter: ['data-theme', 'data-read-motion'] });
    warm().catch(quit);
}

let started = false;

/** Lays the breeze over the front page, or beside an article. Does nothing on other pages, without WebGL2, or when called again. */
export function startBreeze() {
    if (started || !document.querySelector('.vf-front,.vf-article-body,.hoc-spread')) return;
    started = true;
    const fonts = Promise.race([document.fonts?.ready, new Promise((r) => { setTimeout(r, 1200); })]);
    fonts.then(() => setTimeout(() => requestAnimationFrame(begin), 260)); // the ornaments of the page come first
}
