(function () {
    'use strict';
    var svgNs = 'http://www.w3.org/2000/svg';

    function el(tag, attrs, parent) {
        var node = document.createElementNS(svgNs, tag);
        Object.keys(attrs || {}).forEach(function (k) {
            node.setAttribute(k, attrs[k]);
        });
        if (parent) parent.appendChild(node);
        return node;
    }

    function compactNum(v) {
        var sign = v < 0 ? '-' : '';
        var abs = Math.abs(v);
        if (abs >= 1e9) return sign + +(abs / 1e9).toFixed(1) + 'B';
        if (abs >= 1e6) return sign + +(abs / 1e6).toFixed(1) + 'M';
        if (abs >= 1e3) return sign + +(abs / 1e3).toFixed(0) + 'K';
        return sign + String(abs);
    }

    function fmtToman(v) {
        var n = Number(v || 0);
        return (n < 0 ? '-' : '') + Math.abs(n).toLocaleString('en-US') + ' تومان';
    }

    function drawFinanceChart(box) {
        var data = [];
        try {
            data = JSON.parse(box.dataset.panels || '[]');
        } catch (e) {
            data = [];
        }
        box.textContent = '';

        if (!data.length) {
            box.innerHTML = '<div style="text-align:center;padding:42px;color:var(--t3);font-size:.86rem;">پنل فعالی برای نمایش نمودار یافت نشد.</div>';
            return;
        }

        var width = Math.max(box.clientWidth - 8, 320);
        var height = 265;
        var pad = { left: 56, right: 18, top: 18, bottom: 52 };
        var plotW = width - pad.left - pad.right;
        var plotH = height - pad.top - pad.bottom;

        var maxPos = 0;
        var minNeg = 0;
        data.forEach(function (d) {
            maxPos = Math.max(maxPos, d.revenue || 0, d.expenses || 0, d.profit || 0);
            minNeg = Math.min(minNeg, d.profit || 0);
        });
        if (maxPos === 0 && minNeg === 0) maxPos = 100000;
        var topVal = maxPos * 1.15;
        var botVal = minNeg < 0 ? minNeg * 1.15 : 0;
        var span = (topVal - botVal) || 1;

        var yPos = function (v) {
            return pad.top + ((topVal - v) / span) * plotH;
        };
        var zeroY = yPos(0);

        var svg = el('svg', {
            viewBox: '0 0 ' + width + ' ' + height,
            style: 'width:100%;height:' + height + 'px;display:block;overflow:visible;'
        }, box);

        // Horizontal gridlines
        var ticks = 4;
        for (var i = 0; i <= ticks; i++) {
            var tv = botVal + (span / ticks) * i;
            var ty = yPos(tv);
            el('line', {
                x1: pad.left,
                x2: width - pad.right,
                y1: ty.toFixed(1),
                y2: ty.toFixed(1),
                stroke: 'currentColor',
                'stroke-opacity': '0.1',
                'stroke-dasharray': '3 3'
            }, svg);
            var txt = el('text', {
                x: pad.left - 8,
                y: (ty + 3.5).toFixed(1),
                'text-anchor': 'end',
                fill: 'currentColor',
                opacity: '0.6',
                'font-size': '10.5'
            }, svg);
            txt.textContent = compactNum(Math.round(tv));
        }

        // Solid zero baseline
        el('line', {
            x1: pad.left,
            x2: width - pad.right,
            y1: zeroY.toFixed(1),
            y2: zeroY.toFixed(1),
            stroke: 'currentColor',
            'stroke-opacity': '0.32',
            'stroke-width': '1.2'
        }, svg);

        // Tooltip
        box.style.position = 'relative';
        var tip = document.createElement('div');
        tip.style.cssText = 'position:absolute;display:none;pointer-events:none;z-index:20;background:var(--s2,#111827);border:1px solid var(--bd,rgba(255,255,255,.15));border-radius:10px;padding:10px 13px;font-size:12px;line-height:1.8;box-shadow:0 12px 30px rgba(0,0,0,.35);min-width:190px;direction:rtl;text-align:right;color:var(--t1,#f8fafc);';
        box.appendChild(tip);

        var groupW = plotW / data.length;
        var barGap = 5;
        var maxBarW = Math.min(28, Math.max(10, Math.floor((groupW - 24) / 3)));
        var clusterW = maxBarW * 3 + barGap * 2;

        data.forEach(function (d, idx) {
            var cx = pad.left + groupW * idx + groupW / 2;
            var startX = cx - clusterW / 2;

            var bars = [
                { val: d.revenue || 0, color: '#22C55E', name: 'درآمد' },
                { val: d.expenses || 0, color: '#F43F5E', name: 'هزینه' },
                { val: d.profit || 0, color: (d.profit || 0) >= 0 ? '#8B5CF6' : '#EF4444', name: 'سود خالص' }
            ];

            bars.forEach(function (b, bIdx) {
                var bx = startX + bIdx * (maxBarW + barGap);
                var by = b.val >= 0 ? yPos(b.val) : zeroY;
                var bh = Math.max(2, Math.abs(yPos(b.val) - zeroY));
                el('rect', {
                    x: bx.toFixed(1),
                    y: by.toFixed(1),
                    width: maxBarW,
                    height: bh.toFixed(1),
                    rx: '4',
                    fill: b.color,
                    opacity: '0.9'
                }, svg);
            });

            // X-axis label
            var lbl = el('text', {
                x: cx.toFixed(1),
                y: (height - 20).toFixed(1),
                'text-anchor': 'middle',
                fill: 'currentColor',
                opacity: '0.85',
                'font-size': '11'
            }, svg);
            lbl.textContent = d.label;

            // Interactive hit zone per panel group
            var hit = el('rect', {
                x: (pad.left + groupW * idx).toFixed(1),
                y: pad.top,
                width: groupW.toFixed(1),
                height: plotH,
                fill: 'transparent',
                style: 'cursor:pointer;'
            }, svg);

            hit.addEventListener('pointerenter', function () {
                hit.setAttribute('fill', 'currentColor');
                hit.setAttribute('fill-opacity', '0.05');
            });
            hit.addEventListener('pointermove', function (ev) {
                var rect = box.getBoundingClientRect();
                var profitColor = (d.profit || 0) >= 0 ? '#34D399' : '#FB7185';
                tip.innerHTML =
                    '<div style="font-weight:700;margin-bottom:4px;border-bottom:1px solid rgba(255,255,255,.1);padding-bottom:4px;">' + d.fullName + '</div>' +
                    '<div>🟢 درآمد: <b>' + fmtToman(d.revenue) + '</b></div>' +
                    '<div>🔴 هزینه: <b>' + fmtToman(d.expenses) + '</b></div>' +
                    '<div>🟣 سود خالص: <b style="color:' + profitColor + '">' + fmtToman(d.profit) + '</b></div>' +
                    '<div style="opacity:.75;font-size:11px;">تعداد فروش و تمدید: ' + Number(d.sales || 0).toLocaleString('en-US') + '</div>';
                tip.style.display = 'block';
                var x = ev.clientX - rect.left + 14;
                var y = ev.clientY - rect.top - 10;
                if (x + tip.offsetWidth > box.clientWidth - 6) {
                    x = ev.clientX - rect.left - tip.offsetWidth - 14;
                }
                tip.style.left = Math.max(6, x) + 'px';
                tip.style.top = Math.max(6, Math.min(y, box.clientHeight - tip.offsetHeight - 6)) + 'px';
            });
            hit.addEventListener('pointerleave', function () {
                hit.setAttribute('fill', 'transparent');
                hit.removeAttribute('fill-opacity');
                tip.style.display = 'none';
            });
            hit.addEventListener('click', function () {
                if (d.id && box.dataset.linkBase) {
                    window.location.href = box.dataset.linkBase + d.id;
                }
            });
        });
    }

    function renderAll() {
        document.querySelectorAll('.panel-finance-chart').forEach(drawFinanceChart);
    }

    renderAll();
    var tmr;
    window.addEventListener('resize', function () {
        clearTimeout(tmr);
        tmr = setTimeout(renderAll, 150);
    });
})();
