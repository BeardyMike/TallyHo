/* Minimal zero-dependency QR Code SVG generator (Byte mode, EC Level L, Versions 1-6) */
(() => {
    'use strict';

    const EXP = new Uint8Array(256);
    const LOG = new Uint8Array(256);
    for (let i = 0, x = 1; i < 255; i++) {
        EXP[i] = x;
        LOG[x] = i;
        x = (x << 1) ^ (x & 0x80 ? 0x11d : 0);
    }
    EXP[255] = EXP[0];

    function gfMul(a, b) {
        return a === 0 || b === 0 ? 0 : EXP[(LOG[a] + LOG[b]) % 255];
    }

    function rsGenPoly(deg) {
        let p = [1];
        for (let i = 0; i < deg; i++) {
            const next = new Array(p.length + 1).fill(0);
            for (let j = 0; j < p.length; j++) {
                next[j] ^= p[j];
                next[j + 1] ^= gfMul(p[j], EXP[i]);
            }
            p = next;
        }
        return p;
    }

    function rsEncode(data, ecLen) {
        const gen = rsGenPoly(ecLen);
        const res = new Uint8Array(data.length + ecLen);
        res.set(data);
        for (let i = 0; i < data.length; i++) {
            const coef = res[i];
            if (coef !== 0) {
                for (let j = 0; j < gen.length; j++) {
                    res[i + j] ^= gfMul(gen[j], coef);
                }
            }
        }
        return res.slice(data.length);
    }

    // Version specs for EC Level L: [version, totalCodewords, dataCodewords, ecCodewordsPerBlock, alignmentCenters]
    const SPECS = [
        [1, 26, 19, 7, []],
        [2, 44, 34, 10, [6, 18]],
        [3, 70, 55, 15, [6, 22]],
        [4, 100, 80, 20, [6, 26]],
        [5, 134, 108, 26, [6, 30]],
        [6, 172, 136, 18, [6, 34]],
    ];

    function encodeQR(text) {
        const bytes = new TextEncoder().encode(text);
        const spec = SPECS.find((s) => bytes.length + 2 <= s[2]) || SPECS[SPECS.length - 1];
        const [ver, , dataCap, ecLen, align] = spec;
        const size = ver * 4 + 17;

        const bits = [];
        const pushBits = (val, len) => {
            for (let i = len - 1; i >= 0; i--) bits.push((val >> i) & 1);
        };

        pushBits(0b0100, 4); // Byte mode
        pushBits(Math.min(bytes.length, dataCap - 2), 8);
        for (let i = 0; i < Math.min(bytes.length, dataCap - 2); i++) pushBits(bytes[i], 8);
        pushBits(0, Math.min(4, dataCap * 8 - bits.length));
        while (bits.length % 8 !== 0) bits.push(0);
        const pads = [0xec, 0x11];
        for (let i = 0; bits.length < dataCap * 8; i++) pushBits(pads[i % 2], 8);

        const dataBytes = new Uint8Array(dataCap);
        for (let i = 0; i < dataCap; i++) {
            let b = 0;
            for (let j = 0; j < 8; j++) b = (b << 1) | bits[i * 8 + j];
            dataBytes[i] = b;
        }

        const ecBytes = ver === 6
            ? (() => {
                const b1 = dataBytes.slice(0, 68);
                const b2 = dataBytes.slice(68);
                const e1 = rsEncode(b1, 18);
                const e2 = rsEncode(b2, 18);
                const out = [];
                for (let i = 0; i < 68; i++) { out.push(b1[i], b2[i]); }
                for (let i = 0; i < 18; i++) { out.push(e1[i], e2[i]); }
                return out;
            })()
            : [...dataBytes, ...rsEncode(dataBytes, ecLen)];

        const grid = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
        const isFunc = Array.from({ length: size }, () => new Uint8Array(size));

        const setMod = (r, c, v, fn = true) => {
            if (r >= 0 && r < size && c >= 0 && c < size) {
                grid[r][c] = v ? 1 : 0;
                if (fn) isFunc[r][c] = 1;
            }
        };

        const finder = (r, c) => {
            for (let dr = -1; dr <= 7; dr++) {
                for (let dc = -1; dc <= 7; dc++) {
                    const in7 = dr >= 0 && dr <= 6 && dc >= 0 && dc <= 6;
                    const dark = in7 && (dr === 0 || dr === 6 || dc === 0 || dc === 6 || (dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4));
                    setMod(r + dr, c + dc, dark);
                }
            }
        };
        finder(0, 0);
        finder(0, size - 7);
        finder(size - 7, 0);

        for (let i = 8; i < size - 8; i++) {
            setMod(6, i, i % 2 === 0);
            setMod(i, 6, i % 2 === 0);
        }

        if (align.length >= 2) {
            const c = align[1];
            for (let dr = -2; dr <= 2; dr++) {
                for (let dc = -2; dc <= 2; dc++) {
                    setMod(c + dr, c + dc, Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0));
                }
            }
        }

        for (let i = 0; i < 9; i++) {
            if (!isFunc[8][i]) setMod(8, i, 0);
            if (!isFunc[i][8]) setMod(i, 8, 0);
        }
        for (let i = 0; i < 8; i++) {
            setMod(8, size - 1 - i, 0);
            setMod(size - 1 - i, 8, 0);
        }
        setMod(size - 8, 8, 1);

        // Place data bits (mask 0: (r + c) % 2 === 0)
        const allBits = [];
        ecBytes.forEach((b) => { for (let i = 7; i >= 0; i--) allBits.push((b >> i) & 1); });
        let bi = 0;
        for (let right = size - 1; right >= 1; right -= 2) {
            if (right === 6) right = 5;
            for (let vert = 0; vert < size; vert++) {
                for (let j = 0; j < 2; j++) {
                    const c = right - j;
                    const upward = ((right + 1) & 2) === 0;
                    const r = upward ? size - 1 - vert : vert;
                    if (!isFunc[r][c]) {
                        const bit = bi < allBits.length ? allBits[bi++] : 0;
                        grid[r][c] = bit ^ ((r + c) % 2 === 0 ? 1 : 0);
                    }
                }
            }
        }

        // Format info for EC Level L (01) + Mask 0 (000) -> 0x77c4 (111011111000100)
        const fmt = 0x77c4;
        for (let i = 0; i < 15; i++) {
            const mod = (fmt >> i) & 1;
            if (i < 6) setMod(i, 8, mod);
            else if (i < 8) setMod(i + 1, 8, mod);
            else setMod(size - 15 + i, 8, mod);

            if (i < 8) setMod(8, size - 1 - i, mod);
            else if (i < 9) setMod(8, 15 - i, mod);
            else setMod(8, 14 - i, mod);
        }

        return { size, grid };
    }

    window.renderMiniQR = function renderMiniQR(container, url, pxSize = 84) {
        if (!container || !url) return;
        const { size, grid } = encodeQR(url);
        const svgNS = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(svgNS, 'svg');
        svg.setAttribute('viewBox', `0 0 ${size + 2} ${size + 2}`);
        svg.setAttribute('width', String(pxSize));
        svg.setAttribute('height', String(pxSize));
        svg.style.display = 'block';
        svg.style.background = '#FFFFFF';

        const pathParts = [];
        for (let r = 0; r < size; r++) {
            for (let c = 0; c < size; c++) {
                if (grid[r][c] === 1) {
                    pathParts.push(`M${c + 1},${r + 1}h1v1h-1z`);
                }
            }
        }
        const path = document.createElementNS(svgNS, 'path');
        path.setAttribute('d', pathParts.join(''));
        path.setAttribute('fill', '#09090B');
        svg.appendChild(path);
        container.replaceChildren(svg);
    };
})();
