'use strict';

document.documentElement.classList.add('js');

/*
 * Озвучка через speechSynthesis.
 *
 * Голоса приходят асинхронно (voiceschanged), а в Chrome — иногда только после
 * первого обращения. Нажатие до загрузки ставится в очередь, а не теряется.
 * Нет арабского голоса — показываем баннер: молча не звучать нельзя, иначе
 * кажется, что сломана кнопка.
 */
const Speech = (() => {
    const synth = window.speechSynthesis;
    const rate = parseFloat(document.body.dataset.speechRate || '0.8');
    let voices = [];
    let settled = false;
    const queue = [];

    const norm = (lang) => (lang || '').replace('_', '-').toLowerCase();

    function load() {
        voices = synth ? synth.getVoices() : [];
        if (voices.length > 0) {
            settle();
        }
    }

    function settle() {
        if (settled) {
            return;
        }
        settled = true;
        if (document.querySelector('.speak') && !hasArabic()) {
            showBanner();
        }
        while (queue.length > 0) {
            speak(...queue.shift());
        }
    }

    function hasArabic() {
        return voices.some((v) => norm(v.lang).startsWith('ar'));
    }

    function pick(lang) {
        const wanted = norm(lang);
        return voices.find((v) => norm(v.lang) === wanted)
            || voices.find((v) => norm(v.lang).startsWith('ar'));
    }

    function showBanner() {
        const banner = document.getElementById('voice-banner');
        if (banner) {
            banner.hidden = false;
        }
    }

    function speak(text, lang) {
        if (!synth) {
            showBanner();
            return;
        }
        if (!settled) {
            queue.push([text, lang]);
            return;
        }
        const voice = pick(lang || 'ar');
        if (!voice) {
            showBanner();
            return;
        }
        synth.cancel();
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.voice = voice;
        utterance.lang = voice.lang;
        utterance.rate = rate;
        synth.speak(utterance);
    }

    if (synth) {
        load();
        synth.addEventListener('voiceschanged', load);
        // Браузер без голосов событие так и не пришлёт.
        setTimeout(settle, 2000);
    }

    return { speak };
})();

let playing = null;

function playAudio(url, fallback) {
    if (playing) {
        playing.pause();
    }
    playing = new Audio(url);
    playing.play().catch(fallback);
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('.speak');
    if (!button) {
        return;
    }
    event.preventDefault();
    if (button.dataset.audio) {
        playAudio(button.dataset.audio, () => Speech.speak(button.dataset.speak || '', button.dataset.lang));
        return;
    }
    let text = button.dataset.speak || '';
    if (button.dataset.speakFrom) {
        const source = document.querySelector(button.dataset.speakFrom);
        text = source ? source.value : '';
    }
    if (text.trim() !== '') {
        Speech.speak(text, button.dataset.lang);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
    }
});

/*
 * Выбор категорий в форме слова. Без JS форма работает и так: галочки плюс
 * поле «новые через запятую». С JS — поиск по списку, выбранные чипами
 * сверху, «создать „…“», если такой нет.
 *
 * Приведение запроса здесь только для фильтра подсказок; что считать одной
 * категорией, решает сервер (Arab\Text::key, Arab\ArabicText::plain).
 */
const foldQuery = (() => {
    const range = (from, to) => {
        let s = '';
        for (let c = from; c <= to; c++) {
            s += String.fromCharCode(c);
        }
        return s;
    };
    const marks = new RegExp('[' + range(0x0610, 0x061A) + range(0x064B, 0x065F)
        + String.fromCharCode(0x0670) + String.fromCharCode(0x0640) + ']', 'g');
    const alifs = new RegExp('[' + String.fromCharCode(0x0623, 0x0625, 0x0622, 0x0671) + ']', 'g');
    const alif = String.fromCharCode(0x0627);
    const yo = String.fromCharCode(0x0451);
    const ye = String.fromCharCode(0x0435);

    return (text) => text.toLowerCase()
        .replace(marks, '')
        .replace(alifs, alif)
        .split(yo).join(ye)
        .replace(/\s+/g, ' ')
        .trim();
})();

document.querySelectorAll('[data-category-picker]').forEach((picker) => {
    const options = Array.from(picker.querySelectorAll('.category-option'));
    const newField = picker.querySelector('.new-categories');
    const newInput = newField.querySelector('input');
    const form = picker.closest('form');

    const chips = document.createElement('div');
    chips.className = 'chips picked';
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'category-search';
    search.placeholder = 'Найти или создать: оружие / سلاح';
    search.setAttribute('aria-label', 'Найти или создать категорию');
    search.autocomplete = 'off';
    const createButton = document.createElement('button');
    createButton.type = 'button';
    createButton.className = 'button-secondary create-category';
    createButton.hidden = true;

    picker.querySelector('legend').after(chips, search, createButton);
    newField.hidden = true;

    const pending = newInput.value.split(new RegExp('[,;' + String.fromCharCode(0x060C) + ']')).map((s) => s.trim()).filter(Boolean);
    newInput.value = '';
    newInput.disabled = true;

    function addNew(name) {
        const key = foldQuery(name);
        const existing = options.find((o) => o.querySelector('span').textContent.split(' · ').some((n) => foldQuery(n) === key));
        if (existing) {
            existing.querySelector('input').checked = true;
            render();
            return;
        }
        if (pending.some((p) => foldQuery(p) === key)) {
            return;
        }
        pending.push(name);
        render();
    }

    function render() {
        chips.replaceChildren();
        options.forEach((option) => {
            const box = option.querySelector('input');
            if (box.checked) {
                chips.append(chip(option.querySelector('span').textContent, () => {
                    box.checked = false;
                    render();
                }));
            }
        });
        pending.forEach((name, i) => {
            chips.append(chip(name + ' (новая)', () => {
                pending.splice(i, 1);
                render();
            }));
        });
        filter();
    }

    function chip(label, onRemove) {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = 'chip chip-removable';
        el.textContent = label + ' ×';
        el.addEventListener('click', onRemove);
        return el;
    }

    function filter() {
        const q = foldQuery(search.value);
        let exact = false;
        options.forEach((option) => {
            const hay = option.dataset.search;
            const match = q === '' || hay.includes(q);
            option.hidden = !match || (q === '' && options.length > 12 && !option.querySelector('input').checked);
            if (q !== '' && option.querySelector('span').textContent.split(' · ').some((n) => foldQuery(n) === q)) {
                exact = true;
            }
        });
        const raw = search.value.trim();
        createButton.hidden = raw === '' || exact || pending.some((p) => foldQuery(p) === q);
        createButton.textContent = 'Создать «' + raw + '»';
    }

    search.addEventListener('input', filter);
    search.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') {
            return;
        }
        event.preventDefault();
        const visible = options.filter((o) => !o.hidden && !o.querySelector('input').checked);
        if (visible.length === 1 && search.value.trim() !== '') {
            visible[0].querySelector('input').checked = true;
        } else if (!createButton.hidden) {
            addNew(search.value.trim());
        }
        search.value = '';
        render();
    });
    createButton.addEventListener('click', () => {
        addNew(search.value.trim());
        search.value = '';
        render();
        search.focus();
    });
    options.forEach((option) => option.querySelector('input').addEventListener('change', render));

    picker.addEventListener('categories:suggest', (event) => {
        const { ids = [], names = [] } = event.detail || {};
        ids.forEach((id) => {
            const box = picker.querySelector('input[name="categories[]"][value="' + id + '"]');
            if (box) {
                box.checked = true;
            }
        });
        names.forEach(addNew);
        render();
    });

    form.addEventListener('submit', () => {
        form.querySelectorAll('input[data-new-category]').forEach((el) => el.remove());
        pending.forEach((name) => {
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'new_categories[]';
            hidden.value = name;
            hidden.dataset.newCategory = '1';
            form.append(hidden);
        });
    });

    render();
});

/*
 * Кнопка «Заполнить»: сервер спрашивает Gemini и возвращает проверенную
 * карточку. Заполняются только пустые поля; арабское слово заменяется лишь
 * огласованным вариантом тех же букв (это проверяет сервер). Заполненное
 * подсвечивается до первой правки.
 */
document.querySelectorAll('[data-suggest-url]').forEach((box) => {
    const form = box.closest('form');
    const button = box.querySelector('[data-suggest]');
    const status = box.querySelector('.suggest-status');
    const variantsBox = box.querySelector('.suggest-variants');
    const variantList = box.querySelector('.suggest-variant-list');
    const field = (name) => form.elements.namedItem(name);

    function say(lines, isError) {
        status.replaceChildren();
        lines.filter(Boolean).forEach((line) => {
            const p = document.createElement('p');
            p.textContent = line;
            status.append(p);
        });
        status.classList.toggle('suggest-error', Boolean(isError));
        status.hidden = status.childElementCount === 0;
    }

    function mark(el) {
        el.classList.add('suggested');
        el.addEventListener('input', () => el.classList.remove('suggested'), { once: true });
        el.addEventListener('change', () => el.classList.remove('suggested'), { once: true });
    }

    function fillIfEmpty(name, value) {
        const el = field(name);
        if (!el || value === null || value === undefined || value === '' || el.value.trim() !== '') {
            return false;
        }
        el.value = value;
        mark(el);
        return true;
    }

    function openDetailsOf(name) {
        const el = field(name);
        const details = el && el.closest('details');
        if (details) {
            details.open = true;
        }
    }

    function showVariants(variants) {
        variantList.replaceChildren();
        variants.forEach((v) => {
            const label = document.createElement('label');
            label.className = 'check';
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.name = 'suggested_variants[]';
            input.checked = true;
            input.value = JSON.stringify({ dialect_id: v.dialect_id, arabic: v.arabic, transliteration: v.transliteration });
            const text = document.createElement('span');
            text.append(v.dialect_name + ': ');
            const ar = document.createElement('span');
            ar.className = 'ar-inline';
            ar.lang = 'ar';
            ar.dir = 'rtl';
            ar.textContent = v.arabic;
            text.append(ar);
            if (v.transliteration) {
                text.append(' (' + v.transliteration + ')');
            }
            label.append(input, text);
            variantList.append(label);
        });
        variantsBox.hidden = variants.length === 0;
    }

    function apply(s) {
        const arabic = field('arabic');
        if (s.arabic && arabic.value.trim() !== s.arabic) {
            arabic.value = s.arabic;
            mark(arabic);
        }

        if (s.kind) {
            const radio = form.querySelector('input[name="kind"][value="' + s.kind + '"]');
            if (radio && !radio.checked) {
                radio.checked = true;
            }
        }

        fillIfEmpty('translation_ru', s.translation_ru);
        fillIfEmpty('transliteration', s.transliteration);

        let grammar = false;
        grammar = fillIfEmpty('root', s.root) || grammar;
        grammar = fillIfEmpty('plural', s.plural) || grammar;
        grammar = fillIfEmpty('part_of_speech', s.part_of_speech) || grammar;
        grammar = fillIfEmpty('gender', s.gender) || grammar;
        if (grammar) {
            openDetailsOf('root');
        }

        let more = fillIfEmpty('translation_de', s.translation_de);
        more = fillIfEmpty('note', s.note) || more;
        if (more) {
            openDetailsOf('translation_de');
        }

        const picker = form.querySelector('[data-category-picker]');
        if (picker) {
            picker.dispatchEvent(new CustomEvent('categories:suggest', {
                detail: { ids: s.categories || [], names: s.new_categories || [] },
            }));
        }

        showVariants(s.variants || []);

        say([
            'Заполнено — проверь подсвеченные поля перед сохранением.',
            s.other_meanings ? 'Другие значения: ' + s.other_meanings : '',
            ...(s.warnings || []),
        ], false);
    }

    button.addEventListener('click', async () => {
        const data = new FormData();
        data.append('_csrf', field('_csrf').value);
        data.append('arabic', field('arabic').value);
        data.append('translation_ru', field('translation_ru').value);
        const kind = form.querySelector('input[name="kind"]:checked');
        data.append('kind', kind ? kind.value : 'word');

        if (field('arabic').value.trim() === '' && field('translation_ru').value.trim() === '') {
            say(['Введи слово по-арабски или перевод на русский.'], true);
            return;
        }

        button.disabled = true;
        say(['Спрашиваю Gemini… обычно несколько секунд, иногда до минуты.'], false);

        try {
            const response = await fetch(box.dataset.suggestUrl, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.suggestion) {
                say([json.error || 'Не получилось (' + response.status + ').'], true);
                return;
            }
            apply(json.suggestion);
        } catch (e) {
            say(['Нет связи с сервером.'], true);
        } finally {
            button.disabled = false;
        }
    });
});

/*
 * Запись с микрофона в форме «Добавить запись». Без MediaRecorder (старый
 * браузер, нет разрешения) форма остаётся обычной загрузкой файла. Записанное
 * уходит тем же POST, что и файл; сервер приводит webm/m4a к mp3.
 */
document.querySelectorAll('form[data-recorder]').forEach((form) => {
    if (!navigator.mediaDevices || !window.MediaRecorder) {
        return;
    }

    const box = document.createElement('div');
    box.className = 'recorder';
    const recordButton = document.createElement('button');
    recordButton.type = 'button';
    recordButton.className = 'button-secondary';
    recordButton.textContent = '● Записать с микрофона';
    const preview = document.createElement('audio');
    preview.controls = true;
    preview.hidden = true;
    const saveButton = document.createElement('button');
    saveButton.type = 'button';
    saveButton.textContent = 'Сохранить запись';
    saveButton.hidden = true;
    const status = document.createElement('span');
    status.className = 'hint';
    box.append(recordButton, preview, saveButton, status);
    form.querySelector('.recording-file').before(box);

    const mime = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus']
        .find((type) => MediaRecorder.isTypeSupported(type)) || '';
    let recorder = null;
    let blob = null;
    let stream = null;

    recordButton.addEventListener('click', async () => {
        if (recorder && recorder.state === 'recording') {
            recorder.stop();
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch (e) {
            status.textContent = 'Нет доступа к микрофону.';
            return;
        }
        const chunks = [];
        recorder = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
        recorder.addEventListener('dataavailable', (e) => chunks.push(e.data));
        recorder.addEventListener('stop', () => {
            stream.getTracks().forEach((t) => t.stop());
            blob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });
            if (preview.src) {
                URL.revokeObjectURL(preview.src);
            }
            preview.src = URL.createObjectURL(blob);
            preview.hidden = false;
            saveButton.hidden = false;
            recordButton.textContent = '● Записать заново';
            recordButton.classList.remove('recording');
            status.textContent = 'Послушай и сохрани.';
        });
        recorder.start();
        recordButton.textContent = '■ Остановить';
        recordButton.classList.add('recording');
        status.textContent = 'Идёт запись…';
    });

    saveButton.addEventListener('click', async () => {
        if (!blob) {
            return;
        }
        const data = new FormData(form);
        data.delete('audio');
        const ext = blob.type.includes('mp4') ? 'm4a' : (blob.type.includes('ogg') ? 'ogg' : 'webm');
        data.append('audio', blob, 'recording.' + ext);
        saveButton.disabled = true;
        status.textContent = 'Сохраняю…';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const json = await response.json().catch(() => ({}));
            if (response.ok && json.ok) {
                window.location.href = json.redirect;
                window.location.reload();
                return;
            }
            status.textContent = json.error || 'Не сохранилось (' + response.status + ').';
        } catch (e) {
            status.textContent = 'Нет связи с сервером.';
        } finally {
            saveButton.disabled = false;
        }
    });
});
