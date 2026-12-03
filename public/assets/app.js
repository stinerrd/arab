'use strict';

// Строки интерфейса на языке пользователя: сервер кладёт нужные переводы в
// data-i18n на <body> (I18n::JS). Нет перевода — русский текст. {имя} —
// подстановка.
const I18N_STRINGS = JSON.parse(document.body.dataset.i18n || '{}');

function t(text, params) {
    let result = I18N_STRINGS[text] ?? text;
    for (const [name, value] of Object.entries(params || {})) {
        result = result.split('{' + name + '}').join(String(value));
    }
    return result;
}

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
        while (queue.length > 0) {
            speak(...queue.shift());
        }
    }

    // Точный язык (ar-eg), иначе любой голос того же языка: ru → ru-RU,
    // диалект без своего голоса → литературный арабский.
    function pick(lang) {
        const wanted = norm(lang);
        const base = wanted.split('-')[0];
        return voices.find((v) => norm(v.lang) === wanted)
            || voices.find((v) => norm(v.lang).split('-')[0] === base);
    }

    function speak(text, lang) {
        if (!synth) {
            return;
        }
        if (!settled) {
            queue.push([text, lang]);
            return;
        }
        const voice = pick(lang || 'ar');
        if (!voice) {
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

// Подсказка в упражнении: загаданное слово и его звук. Сервер отдаёт их
// только по запросу и помечает вопрос «с подсказкой» — такой ответ не идёт в
// счёт. Кнопка [data-hint-speak] — 🔊; запрос делается один раз на вопрос.
// Текст на языке ar / ru: арабский — справа налево.
function setLangText(element, text, lang) {
    element.textContent = text;
    element.lang = lang;
    element.dir = lang === 'ar' ? 'rtl' : 'auto';
}

// 🔊 у вопроса на арабском — обычная кнопка озвучки; данные — из вопроса.
function setPromptSpeak(button, q) {
    if (!button) {
        return;
    }
    button.dataset.speak = q.prompt;
    if (q.prompt_audio) {
        button.dataset.audio = q.prompt_audio;
    } else {
        delete button.dataset.audio;
    }
}

function practiceHint(form, onStale) {
    const button = form.querySelector('[data-hint-speak]');
    let data = null;
    let pending = null;

    const load = () => {
        if (data) {
            return Promise.resolve(data);
        }
        if (!pending) {
            const body = new FormData();
            body.set('_csrf', form.querySelector('[name=_csrf]').value);
            body.set('token', form.querySelector('[name=token]').value);
            pending = fetch(button.dataset.hintUrl, {
                method: 'POST',
                body,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            })
                .then(async (response) => {
                    const json = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        if (json.stale) {
                            onStale();
                        }
                        throw new Error(json.error || String(response.status));
                    }
                    data = json;
                    return json;
                })
                .finally(() => { pending = null; });
        }
        return pending;
    };

    const play = (hint) => {
        if (hint.audio) {
            playAudio(hint.audio, () => Speech.speak(hint.arabic, 'ar'));
        } else {
            Speech.speak(hint.arabic, 'ar');
        }
    };

    // Нет кнопки — вопрос на арабском, его 🔊 обычная и подсказкой не считается.
    if (button) {
        button.addEventListener('click', (event) => {
            // Общий обработчик .speak не нужен: слова в кнопке ещё нет.
            event.preventDefault();
            event.stopPropagation();
            load().then(play).catch(() => {});
        });
    }

    return {
        load,
        reset: () => { data = null; },
    };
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
    search.placeholder = t('Найти или создать: оружие / {example}', { example: String.fromCharCode(0x0633, 0x0644, 0x0627, 0x062D) });
    search.setAttribute('aria-label', t('Найти или создать категорию'));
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
            chips.append(chip(t('{name} (новая)', { name }), () => {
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
        createButton.textContent = t('Создать «{name}»', { name: raw });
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
        fillIfEmpty('transliteration_ru', s.transliteration_ru);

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
            t('Заполнено — проверь подсвеченные поля перед сохранением.'),
            s.other_meanings ? t('Другие значения: {list}', { list: s.other_meanings }) : '',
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
            say([t('Введи слово по-арабски или перевод на русский.')], true);
            return;
        }

        button.disabled = true;
        say([t('Спрашиваю Gemini… обычно несколько секунд, иногда до минуты.')], false);

        try {
            const response = await fetch(box.dataset.suggestUrl, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.suggestion) {
                say([json.error || t('Не получилось ({status}).', { status: response.status })], true);
                return;
            }
            apply(json.suggestion);
        } catch (e) {
            say([t('Нет связи с сервером.')], true);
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
    recordButton.textContent = t('● Записать с микрофона');
    const preview = document.createElement('audio');
    preview.controls = true;
    preview.hidden = true;
    const saveButton = document.createElement('button');
    saveButton.type = 'button';
    saveButton.textContent = t('Сохранить запись');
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
            status.textContent = t('Нет доступа к микрофону.');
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
            recordButton.textContent = t('● Записать заново');
            recordButton.classList.remove('recording');
            status.textContent = t('Послушай и сохрани.');
        });
        recorder.start();
        recordButton.textContent = t('■ Остановить');
        recordButton.classList.add('recording');
        status.textContent = t('Идёт запись…');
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
        status.textContent = t('Сохраняю…');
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
            status.textContent = json.error || t('Не сохранилось ({status}).', { status: response.status });
        } catch (e) {
            status.textContent = t('Нет связи с сервером.');
        } finally {
            saveButton.disabled = false;
        }
    });
});

// Меню: <details> открывается сам, здесь — закрытие по клику мимо и Escape.
document.querySelectorAll('[data-menu]').forEach((menu) => {
    document.addEventListener('click', (event) => {
        if (menu.open && !menu.contains(event.target)) {
            menu.open = false;
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
});

// Упражнение «выбери перевод»: ответ проверяет сервер (верный вариант в
// страницу не попадает), следующий вопрос приходит JSON — без перезагрузки.
// Без JS та же форма уходит обычным POST.
document.querySelectorAll('[data-choice]').forEach((form) => {
    const part = (name) => form.querySelector('[data-choice-' + name + ']');
    const token = part('token');
    const options = part('options');
    const result = part('result');
    const verdict = part('verdict');
    const answerLink = part('answer');
    const speakButton = part('speak');
    const translit = part('translit');
    const nextButton = part('next');
    const score = part('score');
    const prompt = part('prompt');
    const promptDe = part('prompt-de');
    const promptSpeak = part('prompt-speak');
    let busy = false;
    let answered = false;

    const buttons = () => Array.from(options.querySelectorAll('.choice-option'));
    // loadNext объявлена ниже, к моменту вызова уже есть.
    const hint = practiceHint(form, () => loadNext());

    const showScore = (s) => {
        score.textContent = s.total > 0 ? t('Верно {right} из {total}', s) : '';
    };

    const showError = (message) => {
        verdict.textContent = message;
        verdict.className = 'choice-verdict is-wrong';
        answerLink.textContent = '';
        translit.textContent = '';
        speakButton.hidden = true;
        result.hidden = false;
    };

    const showResult = (json) => {
        answered = true;
        buttons().forEach((button) => {
            const id = Number(button.value);
            button.disabled = true;
            button.classList.toggle('is-answer', id === json.answer);
            button.classList.toggle('is-wrong', id === json.chosen && !json.correct);
            const gloss = json.glosses.find((g) => g.id === id);
            const label = button.querySelector('.choice-translation');
            setLangText(label, gloss ? gloss.text : '', json.glosses_lang);
            label.hidden = false;
        });
        verdict.textContent = json.correct ? (json.hinted ? t('Верно, с подсказкой') : t('Верно!')) : t('Неверно');
        verdict.className = 'choice-verdict ' + (json.correct ? 'is-right' : 'is-wrong');
        answerLink.textContent = json.arabic;
        answerLink.href = json.entryUrl;
        translit.textContent = json.transliteration || '';
        speakButton.hidden = false;
        speakButton.dataset.speak = json.speak;
        speakButton.dataset.lang = json.speak_lang;
        if (json.audio) {
            speakButton.dataset.audio = json.audio;
        } else {
            delete speakButton.dataset.audio;
        }
        result.hidden = false;
        showScore(json.score);
        nextButton.focus();
        speakButton.click();
    };

    const renderQuestion = (q) => {
        token.value = q.token;
        hint.reset();
        setLangText(prompt, q.prompt, q.prompt_lang);
        setPromptSpeak(promptSpeak, q);
        promptDe.textContent = q.translation_de || '';
        promptDe.hidden = !q.translation_de;
        options.replaceChildren(...q.options.map((option, i) => {
            const button = document.createElement('button');
            button.type = 'submit';
            button.className = 'choice-option';
            button.name = 'answer';
            button.value = String(option.id);
            const key = document.createElement('span');
            key.className = 'choice-key';
            key.setAttribute('aria-hidden', 'true');
            key.textContent = String(i + 1);
            const text = document.createElement('span');
            text.className = q.options_lang === 'ar' ? 'ar' : 'choice-text';
            setLangText(text, option.text, q.options_lang);
            const translation = document.createElement('span');
            translation.className = 'choice-translation';
            translation.hidden = true;
            button.append(key, text, translation);
            return button;
        }));
        showScore(q.score);
        result.hidden = true;
        answered = false;
    };

    const loadNext = async () => {
        if (busy) {
            return;
        }
        busy = true;
        nextButton.disabled = true;
        try {
            const response = await fetch(form.action, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const json = await response.json().catch(() => ({}));
            if (response.ok && json.question) {
                renderQuestion(json.question);
            } else {
                window.location.reload();
            }
        } catch (e) {
            showError(t('Нет связи с сервером.'));
        } finally {
            busy = false;
            nextButton.disabled = false;
        }
    };

    const send = async (answerId) => {
        if (busy || answered) {
            return;
        }
        busy = true;
        const data = new FormData(form);
        data.set('answer', answerId);
        buttons().forEach((button) => { button.disabled = true; });
        let retry = false;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const json = await response.json().catch(() => ({}));
            if (response.ok) {
                showResult(json);
                return;
            }
            if (json.stale) {
                retry = true;
                return;
            }
            showError(json.error || t('Не проверилось ({status}).', { status: response.status }));
            buttons().forEach((button) => { button.disabled = false; });
        } catch (e) {
            showError(t('Нет связи с сервером.'));
            buttons().forEach((button) => { button.disabled = false; });
        } finally {
            busy = false;
            if (retry) {
                loadNext();
            }
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (event.submitter && event.submitter.value) {
            send(event.submitter.value);
        }
    });
    nextButton.addEventListener('click', loadNext);

    // 1–5 — вариант, пока не ответил.
    document.addEventListener('keydown', (event) => {
        if (answered || event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input, textarea, select')) {
            return;
        }
        const button = buttons()[Number(event.key) - 1];
        if (button && /^[1-9]$/.test(event.key)) {
            event.preventDefault();
            send(button.value);
        }
    });
});

// Экранная клавиатура изучаемого языка, ряды как на физической: q…] / a…' /
// z…/ . Арабская — стандартная раскладка (Arabic 101), последний ряд — ذ
// (клавиша `), أ إ آ (Shift+H, Shift+Y, Shift+N). Русская — ЙЦУКЕН, ё на
// клавише `. Дальше пробел и стереть. Буквы — числовыми кодами: правило
// проекта, иначе инструменты правки ломают невидимые символы.
const Keyboard = (() => {
    const ch = (...codes) => String.fromCharCode(...codes);
    // язык => ряды [код физической клавиши, коды символа]; range — буквы
    // этого языка, их от раскладки ОС пропускаем как есть.
    const layouts = {
        ar: {
            range: [0x0600, 0x06FF],
            rows: [
                [['KeyQ', 0x0636], ['KeyW', 0x0635], ['KeyE', 0x062B], ['KeyR', 0x0642], ['KeyT', 0x0641], ['KeyY', 0x063A],
                    ['KeyU', 0x0639], ['KeyI', 0x0647], ['KeyO', 0x062E], ['KeyP', 0x062D], ['BracketLeft', 0x062C], ['BracketRight', 0x062F]],
                [['KeyA', 0x0634], ['KeyS', 0x0633], ['KeyD', 0x064A], ['KeyF', 0x0628], ['KeyG', 0x0644], ['KeyH', 0x0627],
                    ['KeyJ', 0x062A], ['KeyK', 0x0646], ['KeyL', 0x0645], ['Semicolon', 0x0643], ['Quote', 0x0637]],
                [['KeyZ', 0x0626], ['KeyX', 0x0621], ['KeyC', 0x0624], ['KeyV', 0x0631], ['KeyB', 0x0644, 0x0627], ['KeyN', 0x0649],
                    ['KeyM', 0x0629], ['Comma', 0x0648], ['Period', 0x0632], ['Slash', 0x0638]],
                [['Backquote', 0x0630], ['Shift+KeyH', 0x0623], ['Shift+KeyY', 0x0625], ['Shift+KeyN', 0x0622]],
            ],
        },
        ru: {
            range: [0x0400, 0x04FF],
            rows: [
                [['KeyQ', 0x0439], ['KeyW', 0x0446], ['KeyE', 0x0443], ['KeyR', 0x043A], ['KeyT', 0x0435], ['KeyY', 0x043D],
                    ['KeyU', 0x0433], ['KeyI', 0x0448], ['KeyO', 0x0449], ['KeyP', 0x0437], ['BracketLeft', 0x0445], ['BracketRight', 0x044A]],
                [['KeyA', 0x0444], ['KeyS', 0x044B], ['KeyD', 0x0432], ['KeyF', 0x0430], ['KeyG', 0x043F], ['KeyH', 0x0440],
                    ['KeyJ', 0x043E], ['KeyK', 0x043B], ['KeyL', 0x0434], ['Semicolon', 0x0436], ['Quote', 0x044D]],
                [['KeyZ', 0x044F], ['KeyX', 0x0447], ['KeyC', 0x0441], ['KeyV', 0x043C], ['KeyB', 0x0438], ['KeyN', 0x0442],
                    ['KeyM', 0x044C], ['Comma', 0x0431], ['Period', 0x044E]],
                [['Backquote', 0x0451]],
            ],
        },
    };

    const insert = (input, text) => {
        input.setRangeText(text, input.selectionStart ?? input.value.length, input.selectionEnd ?? input.value.length, 'end');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    };

    const erase = (input) => {
        const start = input.selectionStart ?? input.value.length;
        const end = input.selectionEnd ?? input.value.length;
        if (start !== end) {
            input.setRangeText('', start, end, 'end');
        } else if (start > 0) {
            input.setRangeText('', start - 1, start, 'end');
        }
        input.dispatchEvent(new Event('input', { bubbles: true }));
    };

    const key = (label, onPress, className) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'key' + (className ? ' ' + className : '');
        button.textContent = label;
        // pointerdown + preventDefault: фокус и каретка остаются в поле.
        button.addEventListener('pointerdown', (event) => event.preventDefault());
        button.addEventListener('click', onPress);
        return button;
    };

    const mount = (container, input, lang) => {
        const layout = layouts[lang] || layouts.ar;
        const byCode = new Map(layout.rows.flat().map(([code, ...chars]) => [code, ch(...chars)]));

        layout.rows.forEach((row, i) => {
            const line = document.createElement('div');
            line.className = 'key-row';
            row.forEach(([, ...chars]) => {
                const text = ch(...chars);
                const button = key(text, () => insert(input, text));
                button.lang = lang;
                line.append(button);
            });
            if (i === layout.rows.length - 1) {
                line.append(key(t('пробел'), () => insert(input, ' '), 'key-space'));
                line.append(key('⌫', () => erase(input), 'key-erase'));
            }
            container.append(line);
        });
        container.hidden = false;

        // Системная клавиатура на телефоне не нужна — есть экранная. Физическая
        // на компьютере работает: с раскладкой ОС изучаемого языка — как есть,
        // с латинской — клавиши переводятся по экранной раскладке.
        input.inputMode = 'none';
        input.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.metaKey || event.altKey || event.key.length !== 1) {
                return;
            }
            const code = event.key.charCodeAt(0);
            if (code >= layout.range[0] && code <= layout.range[1]) {
                return;
            }
            const text = byCode.get((event.shiftKey ? 'Shift+' : '') + event.code) ?? (event.shiftKey ? undefined : byCode.get(event.code));
            if (text !== undefined) {
                event.preventDefault();
                insert(input, text);
            }
        });
    };

    return { mount };
})();

// Упражнение «напиши по-арабски»: проверка — на сервере, через fetch. Не так —
// разбор по буквам и попытка снова; «Дальше» — новый вопрос без перезагрузки.
document.querySelectorAll('[data-typing]').forEach((form) => {
    const part = (name) => form.querySelector('[data-typing-' + name + ']');
    const input = part('input');
    const token = part('token');
    const check = part('check');
    const letters = part('letters');
    const actions = part('actions');
    const result = part('result');
    const verdict = part('verdict');
    const answerLink = part('answer');
    const speakButton = part('speak');
    const translit = part('translit');
    const nextButton = part('next');
    const score = part('score');
    const prompt = part('prompt');
    const promptDe = part('prompt-de');
    const promptSpeak = part('prompt-speak');
    let busy = false;
    let solved = false;

    const keyboard = form.querySelector('[data-keyboard]');
    Keyboard.mount(keyboard, input, keyboard.dataset.keyboard || 'ar');
    const hintWord = form.querySelector('[data-hint-word]');
    const hint = practiceHint(form, () => loadNext());

    // Клик по слову в вопросе показывает ответ, следующий — прячет.
    prompt.classList.add('hint-toggle');
    prompt.tabIndex = 0;
    prompt.setAttribute('role', 'button');
    prompt.title = t('Показать ответ (подсказка)');
    const toggleHint = () => {
        if (!hintWord.hidden) {
            hintWord.hidden = true;
            return;
        }
        hint.load().then((h) => {
            setLangText(hintWord, h.word, h.lang);
            hintWord.classList.toggle('ar', h.lang === 'ar');
            hintWord.classList.toggle('ar-big', h.lang === 'ar');
            hintWord.hidden = false;
        }).catch(() => {});
    };
    prompt.addEventListener('click', toggleHint);
    prompt.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggleHint();
        }
    });

    const showScore = (s) => {
        score.textContent = s.total > 0 ? t('С первой попытки {right} из {total}', s) : '';
    };

    const showLetters = (list) => {
        letters.replaceChildren(...list.map((letter) => {
            const span = document.createElement('span');
            span.className = 'letter letter-' + letter.state;
            span.textContent = letter.char === '' ? String.fromCharCode(0x00A0) : letter.char;
            return span;
        }));
        check.hidden = false;
    };

    const showMessage = (message) => {
        verdict.textContent = message;
        verdict.className = 'choice-verdict is-wrong';
        answerLink.textContent = '';
        translit.textContent = '';
        speakButton.hidden = true;
        nextButton.hidden = true;
        result.hidden = false;
    };

    const showSolved = (json) => {
        solved = true;
        input.readOnly = true;
        actions.hidden = true;
        keyboard.hidden = true;
        verdict.textContent = json.gaveUp ? t('Ответ') : (json.hinted ? t('Верно, с подсказкой') : t('Верно!'));
        verdict.className = 'choice-verdict ' + (json.gaveUp ? 'is-wrong' : 'is-right');
        setLangText(answerLink, json.answer_text, json.answer_lang);
        answerLink.classList.toggle('ar', json.answer_lang === 'ar');
        answerLink.href = json.entryUrl;
        translit.textContent = json.answer_lang === 'ar' ? (json.transliteration || '') : json.arabic;
        speakButton.hidden = false;
        speakButton.dataset.speak = json.speak;
        speakButton.dataset.lang = json.speak_lang;
        if (json.audio) {
            speakButton.dataset.audio = json.audio;
        } else {
            delete speakButton.dataset.audio;
        }
        nextButton.hidden = false;
        result.hidden = false;
        if (!json.gaveUp) {
            check.hidden = true;
        }
        showScore(json.score);
        nextButton.focus();
        speakButton.click();
    };

    const loadNext = async () => {
        if (busy) {
            return;
        }
        busy = true;
        nextButton.disabled = true;
        try {
            const response = await fetch(form.action, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.question) {
                window.location.reload();
                return;
            }
            const q = json.question;
            token.value = q.token;
            hint.reset();
            hintWord.hidden = true;
            hintWord.textContent = '';
            setLangText(prompt, q.prompt, q.prompt_lang);
            setPromptSpeak(promptSpeak, q);
            promptDe.textContent = q.translation_de || '';
            promptDe.hidden = !q.translation_de;
            input.value = '';
            input.readOnly = false;
            check.hidden = true;
            letters.replaceChildren();
            actions.hidden = false;
            keyboard.hidden = false;
            result.hidden = true;
            solved = false;
            showScore(q.score);
            input.focus();
        } catch (e) {
            showMessage(t('Нет связи с сервером.'));
        } finally {
            busy = false;
            nextButton.disabled = false;
        }
    };

    const send = async (giveUp) => {
        if (busy || solved) {
            return;
        }
        const data = new FormData(form);
        if (giveUp) {
            data.set('give_up', '1');
        } else if (input.value.trim() === '') {
            input.focus();
            return;
        }
        busy = true;
        actions.querySelectorAll('button').forEach((b) => { b.disabled = true; });
        let stale = false;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const json = await response.json().catch(() => ({}));
            if (response.ok && json.solved) {
                showSolved(json);
            } else if (response.ok) {
                result.hidden = true;
                showLetters(json.letters);
                input.focus();
            } else if (json.stale) {
                stale = true;
            } else {
                showMessage(json.error || t('Не проверилось ({status}).', { status: response.status }));
            }
        } catch (e) {
            showMessage(t('Нет связи с сервером.'));
        } finally {
            busy = false;
            actions.querySelectorAll('button').forEach((b) => { b.disabled = false; });
            if (stale) {
                loadNext();
            }
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (solved) {
            loadNext();
            return;
        }
        send(event.submitter && event.submitter.name === 'give_up');
    });
    nextButton.addEventListener('click', loadNext);
});
