<?php
$pageTitle = 'Oso Ahia - vomp';
ob_start();
?>
<style>
    .live-dot { animation: livePulse 1.5s infinite; }
    @keyframes livePulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.4; transform: scale(0.85); }
    }
    .oa-buy { background: rgba(16,185,129,.15); border-color: rgba(16,185,129,.35); color:#6ee7b7; }
    .oa-sell { background: rgba(255,97,10,.15); border-color: rgba(255,97,10,.4); color:#ffb07a; }
</style>

<section class="py-8 md:py-12 animate__animated animate__fadeInUp">
    <!-- Header -->
    <div class="text-center mb-8 animate__animated animate__fadeInDown">
        <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-[#ff610a]/10 border border-[#ff610a]/20 text-[#ff610a] text-xs font-black uppercase tracking-widest mb-4">
            <span class="w-2 h-2 rounded-full bg-[#ff610a] live-dot"></span>
            Live Virtual Open Market
        </div>
        <h1 class="text-5xl md:text-6xl font-black text-white tracking-tight mb-3">Oso Ahia <span class="text-gradient">Portal</span></h1>
        <p class="text-gray-400 text-lg max-w-2xl mx-auto">
            Post what you want to <span class="text-emerald-400 font-bold">buy</span> or <span class="text-[#ff8c3a] font-bold">sell</span> in real time.
            Every registered user gets pinged the moment a new post drops.
        </p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
            <span class="px-4 py-2 rounded-xl bg-white/5 border border-white/10 text-sm text-gray-300 font-bold">₦20 = 1 Vomp Coin</span>
            <span class="px-4 py-2 rounded-xl bg-white/5 border border-white/10 text-sm text-gray-300 font-bold"><?php echo OSO_AHIA_POST_COST; ?> VC per post</span>
            <span id="oaLiveCount" class="px-4 py-2 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-sm text-emerald-300 font-bold"></span>
        </div>
    </div>

    <!-- Post button / form -->
    <?php if (!empty($currentUser)): ?>
        <div class="max-w-3xl mx-auto mb-10">
            <button id="oaOpenForm" class="w-full px-6 py-4 rounded-2xl bg-[#ff610a] text-white font-black text-lg shadow-xl shadow-[#ff610a]/20 hover:bg-[#e05500] transition-all animate__animated animate__zoomIn">
                + Post a Buy / Sell Offer
            </button>

            <!-- Post form (hidden) -->
            <div id="oaForm" class="hidden glass-morphism rounded-2xl border border-white/10 p-6 md:p-8 mt-4">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-black text-white">Post to Oso Ahia</h2>
                    <button id="oaCloseForm" class="p-2 rounded-lg text-gray-400 hover:text-white hover:bg-white/5 transition-all">✕</button>
                </div>
                <p class="text-sm text-gray-400 mb-5">Costs <span class="text-[#ff8c3a] font-bold"><?php echo OSO_AHIA_POST_COST; ?> Vomp Coins</span>. Your balance: <span id="oaBalance" class="text-white font-bold"><?php echo (int) ($currentUser['token_balance'] ?? 0); ?></span></p>

                <div class="grid grid-cols-2 gap-3 mb-4">
                    <button type="button" data-type="sell" class="oaTypeBtn oa-sell rounded-xl py-3 font-black text-sm border transition-all disabled:opacity-40">Sell</button>
                    <button type="button" data-type="buy" class="oaTypeBtn rounded-xl py-3 font-black text-sm border border-white/10 bg-white/5 text-gray-300 hover:bg-white/10 transition-all disabled:opacity-40">Buy</button>
                </div>

                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-gray-400 mb-2">Short Title *</label>
                        <input id="oaTitle" type="text" maxlength="255" placeholder="e.g. iPhone 12 Pro Max 256GB" class="w-full rounded-xl px-4 py-3 bg-transparent border border-white/10 focus:border-[#ff610a] focus:outline-none text-white placeholder-gray-600 transition-colors">
                    </div>
                    <div>
                        <label class="block text-xs font-black uppercase tracking-wider text-gray-400 mb-2">Description</label>
                        <textarea id="oaDescription" rows="3" placeholder="A few details about the item/or offer..." class="w-full rounded-xl px-4 py-3 bg-transparent border border-white/10 focus:border-[#ff610a] focus:outline-none text-white placeholder-gray-600 transition-colors"></textarea>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-black uppercase tracking-wider text-gray-400 mb-2">Price (₦) / Offer</label>
                            <input id="oaPrice" type="number" min="0" step="0.01" placeholder="0.00" class="w-full rounded-xl px-4 py-3 bg-transparent border border-white/10 focus:border-[#ff610a] focus:outline-none text-white placeholder-gray-600 transition-colors">
                        </div>
                        <div>
                            <label class="block text-xs font-black uppercase tracking-wider text-gray-400 mb-2">Location</label>
                            <input id="oaLocation" type="text" placeholder="e.g. Lagos" class="w-full rounded-xl px-4 py-3 bg-transparent border border-white/10 focus:border-[#ff610a] focus:outline-none text-white placeholder-gray-600 transition-colors">
                        </div>
                        <div>
                            <label class="block text-xs font-black uppercase tracking-wider text-gray-400 mb-2">Contact Phone</label>
                            <input id="oaPhone" type="text" value="<?php echo htmlspecialchars($currentUser['phone'] ?? ''); ?>" placeholder="WhatsApp number" class="w-full rounded-xl px-4 py-3 bg-transparent border border-white/10 focus:border-[#ff610a] focus:outline-none text-white placeholder-gray-600 transition-colors">
                        </div>
                    </div>
                    <button id="oaSubmit" class="w-full px-6 py-3.5 rounded-xl bg-[#ff610a] text-white font-black hover:bg-[#e05500] transition-all">
                        Publish Post (<?php echo OSO_AHIA_POST_COST; ?> VC)
                    </button>
                    <p id="oaFormMsg" class="text-sm text-center hidden"></p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="max-w-3xl mx-auto mb-10 text-center">
            <a href="/login" class="inline-block px-8 py-4 rounded-2xl bg-[#ff610a] text-white font-black text-lg shadow-xl shadow-[#ff610a]/20 hover:bg-[#e05500] transition-all animate__animated animate__zoomIn">
                Login to Post an Offer
            </a>
            <p class="text-gray-500 text-sm mt-3">Anyone can browse. Logged-in users get pinged when a new post drops.</p>
        </div>
    <?php endif; ?>

    <!-- Feed -->
    <div class="max-w-3xl mx-auto">
        <div class="flex items-center gap-2 mb-5 px-1">
            <svg class="w-5 h-5 text-[#ff610a]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            <h2 class="text-lg font-black text-white uppercase tracking-wider">Live Posts Feed</h2>
        </div>

        <div id="oaFeed" class="space-y-4">
            <?php if (empty($posts)): ?>
                <div class="text-center py-12 glass-morphism rounded-2xl border border-white/10">
                    <p class="text-gray-400">No posts yet. Be the first to post an offer!</p>
                </div>
            <?php else: ?>
                <?php foreach ($posts as $p): ?>
                    <?php echo oso_ahia_post_card($p); ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div id="oaFeedEmpty" class="hidden text-center py-12 glass-morphism rounded-2xl border border-white/10">
            <p class="text-gray-400">No posts yet. Be the first to post an offer!</p>
        </div>
    </div>
</section>

<!-- New post notification banner (in-app ping) -->
<div id="oaPingBanner" class="fixed top-4 left-1/2 -translate-x-1/2 z-[90] w-[calc(100%-2rem)] max-w-md hidden">
    <div class="glass-morphism rounded-2xl border border-[#ff610a]/40 p-4 shadow-2xl flex items-center gap-3 cursor-pointer">
        <div class="w-10 h-10 rounded-xl bg-[#ff610a]/20 flex items-center justify-center text-[#ff610a] flex-shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" /></svg>
        </div>
        <div class="flex-1 min-w-0">
            <p id="oaPingTitle" class="text-white font-black text-sm">New Oso Ahia Post</p>
            <p id="oaPingBody" class="text-gray-400 text-xs truncate"></p>
        </div>
        <span class="text-[#ff610a] font-black text-xs">VIEW</span>
    </div>
</div>

<script>
(function () {
    var loggedIn = <?php echo !empty($currentUser) ? 'true' : 'false'; ?>;
    var selfUserId = <?php echo json_encode($currentUser['id'] ?? null); ?>;
    // The cursor the server returns; used as our "since" for next poll.
    var since = <?php echo json_encode($nextPollSince); ?>;
    // Track posts we already rendered on initial page load so polling doesn't re-show them.
    var seen = {};
    document.querySelectorAll('#oaFeed [data-post-id]').forEach(function (el) {
        seen[el.getAttribute('data-post-id')] = true;
    });

    /* ---------- Post form ---------- */
    var postType = 'sell';
    var openBtn = document.getElementById('oaOpenForm');
    var form = document.getElementById('oaForm');
    if (openBtn) openBtn.addEventListener('click', function () { form.classList.toggle('hidden'); });
    var closeBtn = document.getElementById('oaCloseForm');
    if (closeBtn) closeBtn.addEventListener('click', function () { form.classList.add('hidden'); });

    document.querySelectorAll('.oaTypeBtn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            postType = btn.getAttribute('data-type');
            document.querySelectorAll('.oaTypeBtn').forEach(function (b) {
                b.classList.remove('oa-sell', 'oa-buy', 'bg-[#ff610a]/15', 'border-[#ff610a]/40', 'text-[#ffb07a]', 'bg-emerald-500/15', 'border-emerald-500/40', 'text-emerald-300');
                b.classList.add('border-white/10', 'bg-white/5', 'text-gray-300');
            });
            btn.classList.remove('border-white/10', 'bg-white/5', 'text-gray-300');
            if (postType === 'sell') { btn.classList.add('oa-sell'); } else { btn.classList.add('oa-buy'); }
        });
    });

    var submitBtn = document.getElementById('oaSubmit');
    if (submitBtn) submitBtn.addEventListener('click', function () {
        var title = document.getElementById('oaTitle').value.trim();
        if (!title) { showFormMsg('Please enter a title.', 'text-rose-400'); return; }
        submitBtn.disabled = true;
        submitBtn.textContent = 'Publishing...';
        fetch('/api/oso_ahia_post.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                type: postType,
                title: title,
                description: document.getElementById('oaDescription').value.trim(),
                price: document.getElementById('oaPrice').value,
                location: document.getElementById('oaLocation').value.trim(),
                contact_phone: document.getElementById('oaPhone').value.trim()
            })
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res.success) {
                showFormMsg(res.message + ' Balance: ' + res.token_balance + ' VC', 'text-emerald-400');
                var bal = document.getElementById('oaBalance');
                if (bal) bal.textContent = res.token_balance;
                document.getElementById('oaTitle').value = '';
                document.getElementById('oaDescription').value = '';
                document.getElementById('oaPrice').value = '';
                document.getElementById('oaLocation').value = '';
                // Reload feed so own post appears immediately.
                setTimeout(function () { window.location.reload(); }, 800);
            } else {
                showFormMsg(res.error, 'text-rose-400');
                if (res.code === 'NO_TOKENS') {
                    var link = document.createElement('div');
                    link.className = 'mt-2 text-center';
                    link.innerHTML = '<a href="/tokens" class="inline-block px-4 py-2 rounded-lg bg-[#ff610a] text-white text-xs font-black">Top up Vomp Coins</a>';
                    var m = document.getElementById('oaFormMsg');
                    m.parentNode.insertBefore(link, m.nextSibling);
                }
            }
            submitBtn.disabled = false;
            submitBtn.textContent = 'Publish Post (' + <?php echo json_encode(OSO_AHIA_POST_COST); ?> + ' VC)';
        }).catch(function () {
            showFormMsg('Network error. Please try again.', 'text-rose-400');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Publish Post (' + <?php echo json_encode(OSO_AHIA_POST_COST); ?> + ' VC)';
        });
    });

    function showFormMsg(msg, cls) {
        var el = document.getElementById('oaFormMsg');
        el.className = 'text-sm text-center ' + (cls || 'text-gray-400');
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    /* ---------- Ringtone (Web Audio API, programmatic) ---------- */
    var audioCtx = null;
    function ensureAudioCtx() {
        if (!audioCtx) {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (AC) audioCtx = new AC();
        }
        if (audioCtx && audioCtx.state === 'suspended') audioCtx.resume();
        return audioCtx;
    }
    function playPing() {
        var ctx = ensureAudioCtx();
        if (!ctx) return;
        var now = ctx.currentTime;
        // A pleasant, noticeable "ding-ding" ring.
        [[880, 0], [660, 0.16], [1100, 0.34], [880, 0.5]].forEach(function (entry) {
            var freq = entry[0], t = now + entry[1];
            var osc = ctx.createOscillator();
            var gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = freq;
            osc.connect(gain);
            gain.connect(ctx.destination);
            gain.gain.setValueAtTime(0.0001, t);
            gain.gain.exponentialRampToValueAtTime(0.22, t + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.14);
            osc.start(t);
            osc.stop(t + 0.15);
        });
    }

    /* ---------- In-app ping banner ---------- */
    var banner = document.getElementById('oaPingBanner');
    var bannerTimer = null;
    function showPing(pid, title, body) {
        banner.classList.remove('hidden');
        document.getElementById('oaPingTitle').textContent = title;
        document.getElementById('oaPingBody').textContent = body;
        playPing();
        if (bannerTimer) clearTimeout(bannerTimer);
        bannerTimer = setTimeout(function () { banner.classList.add('hidden'); }, 6000);
    }
    banner.addEventListener('click', function () {
        banner.classList.add('hidden');
        var t = document.getElementById('oaPingTitle');
        document.querySelectorAll('#oaFeed [data-post-id]').forEach(function (el) {
            el.classList.add('ring-2', 'ring-[#ff610a]/60');
        });
        window.scrollTo({ top: document.getElementById('oaFeed').offsetTop - 80, behavior: 'smooth' });
    });

    /* ---------- Poll for new posts ---------- */
    function prependPost(p) {
        if (seen[p.id]) return;
        seen[p.id] = true;
        var empty = document.getElementById('oaFeedEmpty');
        if (empty) empty.classList.add('hidden');
        var feed = document.getElementById('oaFeed');
        if (feed) feed.insertAdjacentHTML('afterbegin', renderPost(p));
    }

    function renderPost(p) {
        var isSell = p.type === 'sell';
        var price = p.price ? '₦' + Number(p.price).toLocaleString() : 'Offer';
        var badge = isSell
            ? '<span class="px-2 py-0.5 rounded-lg bg-[#ff610a]/20 border border-[#ff610a]/40 text-[#ffb07a] text-[10px] font-black uppercase tracking-wider">Selling</span>'
            : '<span class="px-2 py-0.5 rounded-lg bg-emerald-500/20 border border-emerald-500/40 text-emerald-300 text-[10px] font-black uppercase tracking-wider">Buying</span>';
        var desc = p.description ? '<p class="text-sm text-gray-400 mb-2">' + esc(p.description) + '</p>' : '';
        var meta = '';
        if (p.location) meta += '<span>' + esc(p.location) + '</span>';
        if (p.author_name) meta += (meta ? '<span class="text-gray-600">·</span>' : '') + '<span>By ' + esc(p.author_name) + '</span>';
        return '' +
        '<div data-post-id="' + p.id + '" class="glass-morphism rounded-2xl border border-white/10 p-4 md:p-5 animate__animated animate__fadeInUp flex items-start gap-3">' +
            '<div class="w-10 h-10 rounded-xl flex items-center justify-center font-black flex-shrink-0 ' + (isSell ? 'oa-sell' : 'oa-buy') + '">' +
                String((p.author_name || 'V').charAt(0)).toUpperCase() +
            '</div>' +
            '<div class="flex-1 min-w-0">' +
                '<div class="flex items-center gap-2 mb-1">' + badge +
                    '<span class="text-[#ff610a] font-black text-sm md:text-base">' + esc(p.title) + '</span>' +
                '</div>' +
                desc +
                '<div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 mt-1">' + meta + '</div>' +
            '</div>' +
            '<div class="text-right flex-shrink-0">' +
                '<p class="text-base md:text-lg font-black text-white">' + price + '</p>' +
                (p.contact_phone ? '<a href="https://wa.me/' + (String(p.contact_phone).replace(/\D/g,'')) + '" target="_blank" class="inline-block mt-2 px-3 py-1.5 rounded-lg bg-[#25D366]/15 border border-[#25D366]/30 text-[#4ade80] text-xs font-black hover:bg-[#25D366]/25 transition-all">Chat</a>' : '') +
            '</div>' +
        '</div>';
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
        });
    }

    // Only auto-poll every few seconds if user is logged in (notifications are for registered users).
    if (loggedIn) {
        setInterval(function () {
            fetch('/api/oso_ahia_feed.php?since=' + encodeURIComponent(since))
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) return;
                    if (res.since) since = res.since;
                    (res.posts || []).forEach(function (p) {
                        prependPost(p);
                        if (p.user_id !== selfUserId) {
                            showPing(p.id, 'New Oso Ahia Post', (p.type === 'sell' ? 'Selling: ' : 'Buying: ') + p.title);
                        }
                    });
                })
                .catch(function () {});
        }, 4000);
    }

/* ---------- Web push subscription (for registered users) ---------- */
var vapidKeyB64 = '<?php
    require_once __DIR__ . '/../backend/WebPush.php';
    echo webpush_configured() ? webpush_vapid_keys()['public'] : '';
?>';
function urlBase64ToUint8Array(base64String) {
    var padding = '='.repeat((4 - base64String.length % 4) % 4);
    var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(base64);
    var output = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; ++i) output[i] = raw.charCodeAt(i);
    return output;
}
if (loggedIn && vapidKeyB64 && 'serviceWorker' in navigator && 'PushManager' in window) {
    var regRef = null;
    navigator.serviceWorker.ready.then(function (reg) {
        regRef = reg;
        return reg.pushManager.getSubscription();
    }).then(function (sub) {
        if (sub) return sub;
        return regRef.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(vapidKeyB64)
        });
    }).then(function (sub) {
        if (!sub) return;
        function b64(buf) {
            var bytes = new Uint8Array(buf);
            var bin = '';
            for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
            return btoa(bin);
        }
        return fetch('/api/oso_ahia_subscribe.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                endpoint: sub.endpoint,
                keys: {
                    p256dh: b64(sub.getKey('p256dh')),
                    auth: b64(sub.getKey('auth'))
                }
            })
        });
    }).catch(function () {});
}
})();
</script>

<?php
$content = ob_get_clean();
?>
