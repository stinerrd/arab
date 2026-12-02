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

document.addEventListener('click', (event) => {
    const button = event.target.closest('.speak');
    if (!button) {
        return;
    }
    event.preventDefault();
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
