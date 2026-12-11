/**
 * Arka/Voldemort Cloud Service Details & QR Code Flow
 */
(function() {
    'use strict';
    const App = window.App;

    App.renderServices = async function(container) {
        container.innerHTML = `<div style="text-align: center; padding: 40px; color: var(--text-muted);">در حال دریافت سرویس‌های شما...</div>`;

        const res = await App.api('invoices');
        if (!res.status || !Array.isArray(res.obj) || res.obj.length === 0) {
            container.innerHTML = `
                <div class="card" style="text-align: center; padding: 40px 20px;">
                    <div style="font-size: 42px; margin-bottom: 12px; opacity: 0.6;">📦</div>
                    <div style="font-size: 16px; font-weight: 700; margin-bottom: 6px;">شما هنوز سرویسی ندارید</div>
                    <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 20px;">از منوی فروشگاه می‌توانید اشتراک مورد نظر خود را خریداری کنید.</div>
                    <div style="max-width: 200px; margin: 0 auto;">
                        <button class="btn-lime" onclick="App.navigate('shop')">رفتن به فروشگاه</button>
                    </div>
                </div>
            `;
            return;
        }

        App.myServices = res.obj;
        container.innerHTML = `
            <div style="font-size: 14px; font-weight: 700; margin-bottom: 14px;">لیست سرویس‌های فعال:</div>
            ${res.obj.map(s => App.buildServiceCard(s)).join('')}
        `;
    };

    App.openServiceDetail = async function(username) {
        const container = document.getElementById('content-area');
        if (!container) return;

        App.selectedServiceDetail = username;
        document.getElementById('back-button').style.display = 'flex';
        document.getElementById('topbar-title').innerText = 'جزئیات سرویس';

        container.innerHTML = `<div style="text-align: center; padding: 40px; color: var(--text-muted);">در حال بارگذاری اطلاعات سرویس...</div>`;

        const res = await App.api('service', 'GET', { username: username });
        if (!res.status || !res.obj) {
            container.innerHTML = `<div class="card" style="text-align: center; padding: 30px;">اطلاعات این سرویس یافت نشد.</div>`;
            return;
        }

        const s = res.obj;
        let subUrl = s.sub_url || s.subscription_url || '';
        let configs = Array.isArray(s.configs) ? s.configs.slice() : [];

        // Dynamic fallback from service_output if fields are inside array
        if (Array.isArray(s.service_output)) {
            s.service_output.forEach(item => {
                if ((item.type === 'link' || item.type === 'sub') && !subUrl) {
                    subUrl = item.value;
                } else if (item.type === 'config') {
                    if (Array.isArray(item.value)) {
                        item.value.forEach(v => { if (typeof v === 'string' && v && !configs.includes(v)) configs.push(v); });
                    } else if (typeof item.value === 'string' && item.value && !configs.includes(item.value)) {
                        configs.push(item.value);
                    }
                }
            });
        }
        if (!subUrl && configs.length > 0) {
            subUrl = configs[0];
        }
        let currentConfigIndex = 0;

        container.innerHTML = `
            <!-- Subscription Card -->
            <div class="card">
                <div style="font-size: 13.5px; font-weight: 700; margin-bottom: 10px;">لینک اشتراک</div>
                <div style="display: flex; gap: 8px; margin-bottom: 12px;">
                    <input type="text" readonly value="${subUrl}" 
                           style="flex: 1; background: var(--bg-input); border: 1px solid var(--border-color); border-radius: 10px; padding: 10px 14px; color: #fff; font-size: 12px; direction: ltr; text-overflow: ellipsis;">
                    <button class="btn-secondary" onclick="App.copyText('${subUrl}')" style="flex-shrink: 0;">📋 کپی</button>
                </div>
                <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 12px;">این لینک را در برنامه خود وارد کنید تا تمام کانفیگ‌ها به صورت خودکار اضافه شوند.</div>
                <button class="btn-secondary" style="width: 100%; border-color: var(--accent-lime); color: var(--accent-lime);" onclick="App.showQrModal('${subUrl}', 'لینک اشتراک')">
                    📱 نمایش کد QR
                </button>
            </div>

            <!-- Single Configs Slider Card -->
            ${configs.length > 0 ? `
                <div class="card">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                        <span style="font-size: 13.5px; font-weight: 700;">کانفیگ‌های مجزا</span>
                        <span style="font-size: 12px; color: var(--text-secondary);" id="config-counter">کانفیگ ۱ از ${configs.length}</span>
                    </div>

                    <div style="display: flex; gap: 8px; margin-bottom: 12px;">
                        <input type="text" readonly id="config-input" value="${configs[0]}" 
                               style="flex: 1; background: var(--bg-input); border: 1px solid var(--border-color); border-radius: 10px; padding: 10px 14px; color: #fff; font-size: 12px; direction: ltr; text-overflow: ellipsis;">
                        <button class="btn-secondary" id="config-copy-btn" onclick="App.copyText('${configs[0]}')" style="flex-shrink: 0;">📋 کپی</button>
                    </div>

                    <button class="btn-secondary" style="width: 100%; margin-bottom: 14px;" id="config-qr-btn" onclick="App.showQrModal('${configs[0]}', 'کانفیگ')">
                        📱 نمایش کد QR
                    </button>

                    <div style="display: flex; gap: 10px;">
                        <button class="btn-secondary" id="prev-config-btn" style="flex: 1;" ${configs.length <= 1 ? 'disabled' : ''}>&lsaquo; کانفیگ قبلی</button>
                        <button class="btn-secondary" id="next-config-btn" style="flex: 1;" ${configs.length <= 1 ? 'disabled' : ''}>کانفیگ بعدی &rsaquo;</button>
                    </div>
                </div>
            ` : ''}

            <!-- Service Actions Card -->
            <div class="card">
                <div style="font-size: 13.5px; font-weight: 700; margin-bottom: 14px;">مدیریت سرویس</div>
                <button class="btn-lime" style="margin-bottom: 12px;" onclick="App.openRenewModal('${s.username}')">
                    🔄 تمدید سرویس
                </button>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <button class="btn-secondary" style="width: 100%; justify-content: flex-start;" onclick="App.copyText('${configs.join('\\n')}')">
                        📋 کپی تمامی کانفیگ‌ها
                    </button>
                    <button class="btn-secondary" style="width: 100%; justify-content: flex-start;" onclick="App.navigate('tutorials')">
                        📱 راهنمای اتصال و آموزش‌ها
                    </button>
                    <button class="btn-secondary" style="width: 100%; justify-content: flex-start;" onclick="App.navigate('support')">
                        🎧 پشتیبانی این سرویس
                    </button>
                </div>
            </div>
        `;

        // Bind config slider
        if (configs.length > 1) {
            const nextBtn = document.getElementById('next-config-btn');
            const prevBtn = document.getElementById('prev-config-btn');
            const inp = document.getElementById('config-input');
            const counter = document.getElementById('config-counter');
            const copyBtn = document.getElementById('config-copy-btn');
            const qrBtn = document.getElementById('config-qr-btn');

            const updateSlider = (idx) => {
                currentConfigIndex = idx;
                inp.value = configs[idx];
                counter.innerText = `کانفیگ ${idx + 1} از ${configs.length}`;
                copyBtn.onclick = () => App.copyText(configs[idx]);
                qrBtn.onclick = () => App.showQrModal(configs[idx], `کانفیگ ${idx + 1}`);
            };

            nextBtn.onclick = () => {
                const nextIdx = (currentConfigIndex + 1) % configs.length;
                updateSlider(nextIdx);
            };

            prevBtn.onclick = () => {
                const prevIdx = (currentConfigIndex - 1 + configs.length) % configs.length;
                updateSlider(prevIdx);
            };
        }
    };

    App.showQrModal = function(text, title) {
        if (!text) return;
        let modal = document.getElementById('qr-modal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'qr-modal';
            modal.style.cssText = `
                position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 9999;
                display: flex; align-items: center; justify-content: center; padding: 20px;
                backdrop-filter: blur(4px);
            `;
            modal.innerHTML = `
                <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 20px; padding: 24px; max-width: 320px; width: 100%; text-align: center;">
                    <div style="font-weight: 700; font-size: 16px; margin-bottom: 16px;" id="qr-modal-title">کد QR</div>
                    <div id="qrcode-box" style="background: #fff; padding: 16px; border-radius: 12px; display: inline-block; margin-bottom: 18px;"></div>
                    <button class="btn-lime" onclick="document.getElementById('qr-modal').style.display='none'">بستن</button>
                </div>
            `;
            document.body.appendChild(modal);
            modal.addEventListener('click', (e) => {
                if (e.target === modal) modal.style.display = 'none';
            });
        }

        document.getElementById('qr-modal-title').innerText = title || 'کد QR';
        const box = document.getElementById('qrcode-box');
        box.innerHTML = '';

        if (window.QRCode) {
            new window.QRCode(box, {
                text: text,
                width: 200,
                height: 200,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: window.QRCode.CorrectLevel.M
            });
        } else {
            box.innerHTML = `<img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=${encodeURIComponent(text)}" width="200" height="200">`;
        }

        modal.style.display = 'flex';
    };

    App.openRenewModal = async function(username) {
        let modal = document.getElementById('renew-modal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'renew-modal';
            modal.style.cssText = `
                position: fixed; inset: 0; background: rgba(0,0,0,0.82); z-index: 9998;
                display: flex; align-items: center; justify-content: center; padding: 16px;
                backdrop-filter: blur(6px); overflow-y: auto;
            `;
            modal.addEventListener('click', (e) => {
                if (e.target === modal) modal.style.display = 'none';
            });
            document.body.appendChild(modal);
        }

        modal.innerHTML = `
            <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 20px; padding: 22px; max-width: 420px; width: 100%; max-height: 85vh; overflow-y: auto;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <div style="font-weight:800; font-size:16px;">🔄 تمدید سرویس</div>
                    <button class="btn-secondary" style="padding:4px 10px;" onclick="document.getElementById('renew-modal').style.display='none'">✕</button>
                </div>
                <div style="text-align:center; padding:24px; color:var(--text-muted);">در حال دریافت پلن‌های تمدید...</div>
            </div>
        `;
        modal.style.display = 'flex';

        const res = await App.api('renew_options', 'GET', { username: username });
        if (!res || !res.status || !res.obj) {
            modal.querySelector('div').innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <div style="font-weight:800; font-size:16px;">🔄 تمدید سرویس</div>
                    <button class="btn-secondary" style="padding:4px 10px;" onclick="document.getElementById('renew-modal').style.display='none'">✕</button>
                </div>
                <div style="text-align:center; padding:18px; color:#f87171;">${(res && res.msg) || 'خطا در دریافت پلن‌های تمدید'}</div>
            `;
            return;
        }

        const info = res.obj;
        const isUnlim = info.is_unlimited == 1;
        const plans = Array.isArray(info.plans) ? info.plans : [];

        if (plans.length === 0) {
            modal.querySelector('div').innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <div style="font-weight:800; font-size:16px;">🔄 تمدید سرویس</div>
                    <button class="btn-secondary" style="padding:4px 10px;" onclick="document.getElementById('renew-modal').style.display='none'">✕</button>
                </div>
                <div style="text-align:center; padding:18px; color:var(--text-secondary);">پلن فعالی برای تمدید این سرویس یافت نشد.</div>
            `;
            return;
        }

        const cardsHtml = plans.map(p => {
            const isCust = !isUnlim && p.custom_volume_enabled == 1;
            const minV = p.min_volume_gb;
            const maxV = p.max_volume_gb;
            const pGb = p.price_per_gb;
            const initPrice = isCust ? (minV * pGb) : p.price;

            return `
                <div style="background:rgba(0,0,0,0.28); border:1px solid var(--border-color); border-radius:14px; padding:14px; margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <span style="font-weight:700; font-size:14px; color:#fff;">${p.name}</span>
                        <span style="font-size:11.5px; color:var(--accent-lime); background:rgba(212,248,60,0.12); padding:3px 9px; border-radius:10px;">
                            ${p.time_days > 0 ? p.time_days + ' روزه' : 'نامحدود'}
                        </span>
                    </div>
                    ${isCust ? `
                        <div style="margin-bottom:10px;">
                            <label style="font-size:12px; color:var(--text-secondary); display:block; margin-bottom:6px;">
                                حجم مورد نظر (بین ${minV} تا ${maxV} گیگابایت):
                            </label>
                            <input type="number" id="renew-vol-${p.code_product}" min="${minV}" max="${maxV}" value="${minV}"
                                   oninput="App.updateRenewCustomPrice('${p.code_product}', this.value, ${pGb}, ${minV}, ${maxV})"
                                   style="width:100%; background:var(--bg-input); border:1px solid var(--border-color); border-radius:10px; padding:9px 12px; color:#fff; font-size:14px; direction:ltr; text-align:center;">
                            <div style="font-size:11px; color:var(--text-muted); margin-top:4px; display:flex; justify-content:space-between;">
                                <span>حداقل: ${minV} GB</span>
                                <span>هر گیگ: ${Number(pGb).toLocaleString('fa-IR')} تومان</span>
                                <span>حداکثر: ${maxV} GB</span>
                            </div>
                        </div>
                    ` : `
                        <div style="font-size:12px; color:var(--text-secondary); margin-bottom:8px;">
                            ${p.is_unlimited == 1 ? 'حجم: <b style="color:#fff;">نامحدود</b>' : 'حجم: <b style="color:#fff;">' + p.traffic_gb + ' گیگابایت</b>'}
                        </div>
                    `}
                    <div style="display:flex; justify-content:space-between; align-items:center; padding-top:8px; border-top:1px solid var(--border-light);">
                        <div style="font-size:14.5px; font-weight:800; color:var(--accent-lime);" id="renew-price-${p.code_product}">
                            ${Number(initPrice).toLocaleString('fa-IR')} تومان
                        </div>
                        <button class="btn-lime" style="width:auto; padding:8px 18px; font-size:12.5px;"
                                onclick="App.submitRenewService('${info.username}', '${p.code_product}', ${isCust}, ${minV}, ${maxV})">
                            تأیید و تمدید
                        </button>
                    </div>
                </div>
            `;
        }).join('');

        modal.innerHTML = `
            <div style="background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 20px; padding: 22px; max-width: 420px; width: 100%; max-height: 85vh; overflow-y: auto;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                    <div style="font-weight:800; font-size:16px;">🔄 تمدید سرویس</div>
                    <button class="btn-secondary" style="padding:4px 10px;" onclick="document.getElementById('renew-modal').style.display='none'">✕</button>
                </div>
                <div style="font-size:12px; color:var(--text-secondary); margin-bottom:14px;">
                    سرویس: <b style="color:#fff; direction:ltr; display:inline-block;">${info.username}</b>
                    • نوع: <b style="color:var(--accent-lime);">${isUnlim ? 'نامحدود' : 'حجمی'}</b>
                </div>
                ${cardsHtml}
            </div>
        `;
    };

    App.updateRenewCustomPrice = function(codeProd, val, pricePerGb, minV, maxV) {
        const el = document.getElementById(`renew-price-${codeProd}`);
        if (!el) return;
        const n = parseInt(val, 10);
        if (isNaN(n) || n < minV || n > maxV) {
            el.innerHTML = `<span style="color:#f87171; font-size:12px;">محدوده مجاز: ${minV} تا ${maxV} GB</span>`;
            return;
        }
        el.innerText = Number(n * pricePerGb).toLocaleString('fa-IR') + ' تومان';
    };

    App.submitRenewService = async function(username, codeProd, isCustom, minV, maxV) {
        const payload = { username: username, code_product: codeProd };
        if (isCustom) {
            const inp = document.getElementById(`renew-vol-${codeProd}`);
            const vol = inp ? parseInt(inp.value, 10) : 0;
            if (isNaN(vol) || vol <= 0 || vol < minV || vol > maxV) {
                App.toast(`حجم انتخابی باید بین ${minV} تا ${maxV} گیگابایت باشد.`, true);
                return;
            }
            payload.custom_volume_gb = vol;
        }
        App.toast('در حال انجام تمدید سرویس...');
        const res = await App.api('renew_service', 'POST', payload);
        if (res && res.status) {
            const modal = document.getElementById('renew-modal');
            if (modal) modal.style.display = 'none';
            App.toast(res.msg || 'سرویس با موفقیت تمدید شد!');
            await App.refreshUserData();
            App.openServiceDetail(username);
        } else {
            App.toast((res && res.msg) || 'خطا در تمدید سرویس.', true);
        }
    };

})();
