<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $tv->name }}{{ $preview ? ' · pré-visualização' : '' }}</title>
<style>
html,body{margin:0;height:100%;background:#000;color:#fff;font-family:Roboto,"Segoe UI",Arial,sans-serif;overflow:hidden;cursor:none}
#stage{position:fixed;inset:0;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center}
#stage img,#stage video{max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain;background:#000}
.menu{box-sizing:border-box;width:100%;height:100%;padding:5vh 6vw;display:flex;flex-direction:column;background:#06687c}
.menu h1{margin:0 0 3vh;font-size:7vh;font-weight:700;letter-spacing:0;color:#fff;border-bottom:.3vh solid #ffffff40;padding-bottom:2vh}
.menu .rows{flex:1;display:flex;flex-direction:column;justify-content:flex-start}
.menu .category{font-size:3.4vh;text-transform:uppercase;letter-spacing:.12em;color:#bfe3ea;margin:2.2vh 0 .8vh}
.menu .row{display:flex;align-items:baseline;font-size:4.6vh;line-height:1.35}
.menu .name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.menu .dots{flex:1;border-bottom:.35vh dotted #5da3b0;margin:0 1.2vw;min-width:2vw;transform:translateY(-1vh)}
.menu .price{white-space:nowrap;font-weight:700}
.menu .page{font-size:2.6vh;color:#bfe3ea;text-align:right}
.standby{font-size:3vh;color:#8ea6b5;text-align:center}
.preview-bar{position:fixed;left:0;right:0;top:0;z-index:5;background:#fff3dc;color:#8c540d;font:600 15px/1.4 Arial,sans-serif;padding:8px 14px;cursor:auto}
.preview-bar a{color:#8c540d}
body.preview #stage{top:44px}
.preview-bar ul{margin:4px 0 0;padding-left:18px;font-weight:400}
</style>
</head>
<body class="{{ $preview ? 'preview' : '' }}">
@if($preview)
<div class="preview-bar" role="status">Pré-visualização de {{ $tv->code }} · {{ $tv->name }}: o que a TV passaria se fosse publicado agora (não altera a TV). <a href="{{ route('adm.tvs.index') }}">Voltar às TVs</a><ul id="problems"></ul></div>
@endif
<main id="stage" aria-live="off"><p class="standby">{{ $tv->name }}</p></main>
<script type="application/json" id="tv-config">{!! json_encode(['manifest' => $manifestUrl, 'media' => $mediaUrl, 'preview' => $preview, 'name' => $tv->name, 'sw' => $preview ? null : route('tv.sw', [], false), 'start' => route('tv.start', [], false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>
<script>
/*
 * DEV-B TV player. Written without modern syntax on purpose: the TVs' browsers are not yet known (D-15).
 * Rules (RN-23, TS-54): a new publication only replaces the one in play after every file has been downloaded whole;
 * without the server, the last complete publication keeps playing; technical state goes to the ADM, never the screen.
 */
(function () {
    var config = JSON.parse(document.getElementById('tv-config').textContent);
    var stage = document.getElementById('stage');
    var KEY = 'tv-active';
    var MEDIA_CACHE = 'tv-media';
    var canCache = !config.preview && window.isSecureContext && 'caches' in window;
    var state = load() || {publication: null, menu: null, menuAt: 0, offset: 0, utcOffset: 120, maxAge: 720};
    var lastError = '';
    var staging = null;
    var position = {};
    var timer = null;
    var current = null;
    var pollSeconds = 30;

    function load() {
        if (config.preview) { return null; }
        try { return JSON.parse(window.localStorage.getItem(KEY)); } catch (e) { return null; }
    }
    function save() {
        if (config.preview) { return; }
        try { window.localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { lastError = 'Sem espaço local para guardar a publicação.'; }
    }
    function request(url, type, done) {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', url, true);
        if (type) { xhr.responseType = type; }
        xhr.timeout = type === 'blob' ? 600000 : 15000;
        xhr.onload = function () { done(xhr.status, xhr.response); };
        xhr.onerror = xhr.ontimeout = xhr.onabort = function () { done(0, null); };
        xhr.send();
    }
    function assetUrl(asset) { return asset.url || (config.media + asset.checksum); }
    function assetFor(checksum) {
        var assets = (state.publication && state.publication.assets) || [];
        for (var i = 0; i < assets.length; i++) { if (assets[i].checksum === checksum) { return assets[i]; } }
        return null;
    }

    /* Downloads every file of the publication; calls back true only when all arrived whole. */
    function stage_files(publication, done) {
        if (config.preview) { done(true); return; }
        var assets = publication.assets || [];
        var index = 0;
        var cache = null;
        function next() {
            if (index >= assets.length) { done(true); return; }
            var asset = assets[index++];
            var url = assetUrl(asset);
            if (cache) {
                cache.match(url).then(function (hit) { if (hit) { next(); } else { fetchOne(asset, url); } }, function () { fetchOne(asset, url); });
            } else {
                fetchOne(asset, url);
            }
        }
        function fetchOne(asset, url) {
            request(url, 'blob', function (status, blob) {
                if (status !== 200 || !blob || blob.size !== asset.size) {
                    lastError = status === 401 ? '' : 'Download incompleto de um ficheiro da publicação ' + publication.number + '; continua a anterior.';
                    if (status === 401) { revoked(); }
                    done(false);
                    return;
                }
                if (!cache) { next(); return; }
                cache.put(url, new Response(blob, {headers: {'Content-Type': asset.mime, 'Content-Length': String(asset.size)}})).then(next, function () {
                    lastError = 'Sem espaço na TV para guardar a publicação ' + publication.number + '.';
                    done(false);
                });
            });
        }
        if (canCache) {
            caches.open(MEDIA_CACHE).then(function (opened) { cache = opened; next(); }, function () { next(); });
        } else {
            next();
        }
    }

    /* Keeps only the files of the publication in play. */
    function prune(publication) {
        if (!canCache) { return; }
        var keep = {};
        for (var i = 0; i < (publication.assets || []).length; i++) { keep[config.media + publication.assets[i].checksum] = true; }
        caches.open(MEDIA_CACHE).then(function (cache) {
            cache.keys().then(function (keys) {
                for (var j = 0; j < keys.length; j++) {
                    var path = new URL(keys[j].url).pathname;
                    if (!keep[path]) { cache['delete'](keys[j]); }
                }
            });
        });
    }

    /* The first page load happens before the service worker controls it: keep a copy of the player for restarts. */
    var shellSaved = false;
    function saveShell() {
        if (shellSaved || !canCache || !window.fetch) { return; }
        shellSaved = true;
        fetch('/tv/leitor', {credentials: 'same-origin', cache: 'no-store'}).then(function (response) {
            if (response.ok && !response.redirected) { return caches.open('tv-shell').then(function (cache) { return cache.put('/tv/leitor', response); }); }
        })['catch'](function () { shellSaved = false; });
    }

    function revoked() {
        try { window.localStorage.removeItem(KEY); } catch (e) {}
        if ('caches' in window && window.isSecureContext) { caches['delete'](MEDIA_CACHE); caches['delete']('tv-shell'); }
        window.location.href = config.start;
    }

    function poll() {
        var url = config.manifest;
        if (!config.preview) {
            url += '?a=' + (state.publication ? state.publication.number : '') + '&m=' + (state.menu ? state.menu.hash : '') + '&e=' + encodeURIComponent(lastError);
        }
        request(url, 'text', function (status, body) {
            setTimeout(poll, pollSeconds * 1000);
            if (status === 401) { if (!config.preview) { revoked(); } return; }
            if (status !== 200) { lastError = status ? 'O servidor respondeu ' + status + '.' : ''; return; }
            var data;
            try { data = JSON.parse(body); } catch (e) { lastError = 'Manifesto ilegível.'; return; }
            pollSeconds = data.poll_seconds || 30;
            saveShell();
            state.offset = data.server_time - new Date().getTime();
            state.utcOffset = data.utc_offset_minutes;
            state.maxAge = data.menu_max_age_minutes;
            if (data.problems) { showProblems(data.problems); }
            if (data.menu) { state.menu = data.menu; state.menuAt = data.server_time; }
            var incoming = data.publication;
            if (!incoming) { state.publication = null; save(); if (!current) { play(); } return; }
            if (state.publication && state.publication.checksum === incoming.checksum) {
                state.publication.number = incoming.number;
                save();
                if (!current) { play(); }
                return;
            }
            if (staging === incoming.checksum) { return; }
            staging = incoming.checksum;
            stage_files(incoming, function (complete) {
                staging = null;
                if (!complete) {
                    if (!config.preview && lastError) { request(config.manifest + '?a=' + (state.publication ? state.publication.number : '') + '&m=' + (state.menu ? state.menu.hash : '') + '&e=' + encodeURIComponent(lastError), 'text', function () {}); }
                    if (!current) { play(); }
                    return;
                }
                lastError = '';
                state.publication = incoming;
                save();
                prune(incoming);
                position = {};
                play();
                /* Tell the ADM at once that the new publication is in play, rather than at the next poll. */
                if (!config.preview) { request(config.manifest + '?a=' + incoming.number + '&m=' + (state.menu ? state.menu.hash : '') + '&e=', 'text', function () {}); }
            });
        });
    }

    function showProblems(problems) {
        var list = document.getElementById('problems');
        if (!list) { return; }
        list.innerHTML = '';
        for (var i = 0; i < problems.length; i++) { var li = document.createElement('li'); li.textContent = problems[i]; list.appendChild(li); }
    }

    function localMinute() {
        var minutes = Math.floor((new Date().getTime() + (state.offset || 0)) / 60000) + (state.utcOffset || 0);
        return ((minutes % 1440) + 1440) % 1440;
    }
    function playlistNow() {
        var publication = state.publication;
        if (!publication) { return null; }
        var minute = localMinute();
        for (var i = 0; i < publication.slots.length; i++) {
            var slot = publication.slots[i];
            if (slot.start <= minute && minute < slot.end) { return {key: 's' + i, items: slot.items}; }
        }
        return publication['default'] ? {key: 'd', items: publication['default'].items} : null;
    }
    function menuFresh() {
        return state.menu && (new Date().getTime() + (state.offset || 0) - state.menuAt) < state.maxAge * 60000;
    }

    function clear() {
        if (timer) { clearTimeout(timer); timer = null; }
        while (stage.firstChild) { stage.removeChild(stage.firstChild); }
    }
    function standby() {
        clear();
        current = null;
        var p = document.createElement('p');
        p.className = 'standby';
        p.textContent = config.name;
        stage.appendChild(p);
        timer = setTimeout(play, 10000);
    }

    function play() {
        var list = playlistNow();
        if (!list || !list.items.length) { standby(); return; }
        for (var tries = 0; tries < list.items.length; tries++) {
            var index = (position[list.key] || 0) % list.items.length;
            position[list.key] = index + 1;
            if (show(list.items[index])) { return; }
        }
        standby();
    }

    function show(item) {
        if (item.type === 'menu') { return showMenu(item); }
        var asset = assetFor(item.asset);
        if (!asset) { return false; }
        clear();
        current = item;
        if (item.type === 'image') {
            var img = document.createElement('img');
            img.alt = '';
            /* Wait a second before the next item: a whole playlist of broken files must not spin the TV. */
            img.onerror = function () { lastError = 'Uma imagem não abriu neste browser.'; clearTimeout(timer); timer = setTimeout(play, 1000); };
            img.src = assetUrl(asset);
            stage.appendChild(img);
            timer = setTimeout(play, item.duration * 1000);
            return true;
        }
        var video = document.createElement('video');
        video.muted = true;
        video.autoplay = true;
        video.setAttribute('playsinline', '');
        video.setAttribute('muted', '');
        video.onended = play;
        video.onerror = function () { lastError = 'Um vídeo não abriu neste browser (formato ou codec).'; clearTimeout(timer); timer = setTimeout(play, 1000); };
        video.src = assetUrl(asset);
        stage.appendChild(video);
        var attempt = video.play && video.play();
        if (attempt && attempt['catch']) { attempt['catch'](function () { lastError = 'O browser recusou reproduzir o vídeo sozinho.'; }); }
        /* With no duration the video plays to the end; a cap stops a stalled video from holding the screen. */
        timer = setTimeout(play, (item.duration || 3600) * 1000);
        return true;
    }

    var PAGE_ROWS = 11;
    function showMenu(item) {
        if (!menuFresh()) { return false; }
        var categories = [];
        for (var i = 0; i < state.menu.categories.length; i++) {
            var category = state.menu.categories[i];
            if (!item.category || category.id === item.category) { categories.push(category); }
        }
        var rows = [];
        for (var c = 0; c < categories.length; c++) {
            if (!item.category) { rows.push({heading: categories[c].name}); }
            for (var p = 0; p < categories[c].products.length; p++) { rows.push(categories[c].products[p]); }
        }
        if (!rows.length) { return false; }
        var pages = [];
        for (var r = 0; r < rows.length; r += PAGE_ROWS) { pages.push(rows.slice(r, r + PAGE_ROWS)); }
        var title = item.title || (item.category && categories.length ? categories[0].name : 'Menu');
        var seconds = Math.max(5, Math.floor(item.duration / pages.length));
        current = item;
        var page = 0;
        function render() {
            clear();
            var box = document.createElement('section');
            box.className = 'menu';
            var h = document.createElement('h1');
            h.textContent = title;
            box.appendChild(h);
            var list = document.createElement('div');
            list.className = 'rows';
            var chunk = pages[page];
            for (var k = 0; k < chunk.length; k++) {
                var line = document.createElement('div');
                if (chunk[k].heading) {
                    line.className = 'category';
                    line.textContent = chunk[k].heading;
                } else {
                    line.className = 'row';
                    var name = document.createElement('span'); name.className = 'name'; name.textContent = chunk[k].name;
                    var dots = document.createElement('span'); dots.className = 'dots';
                    var price = document.createElement('span'); price.className = 'price'; price.textContent = chunk[k].price;
                    line.appendChild(name); line.appendChild(dots); line.appendChild(price);
                }
                list.appendChild(line);
            }
            box.appendChild(list);
            if (pages.length > 1) {
                var counter = document.createElement('div'); counter.className = 'page'; counter.textContent = (page + 1) + ' / ' + pages.length;
                box.appendChild(counter);
            }
            stage.appendChild(box);
            page++;
            timer = setTimeout(page < pages.length ? render : play, seconds * 1000);
        }
        render();
        return true;
    }

    if (config.sw && window.isSecureContext && 'serviceWorker' in navigator) {
        navigator.serviceWorker.register(config.sw, {scope: '/tv/'})['catch'](function () { lastError = 'O browser recusou guardar o leitor para arrancar sem servidor.'; });
    }
    if (state.publication) { play(); }
    poll();
})();
</script>
</body>
</html>
