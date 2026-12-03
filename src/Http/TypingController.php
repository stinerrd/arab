<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Practice\Queue;
use Arab\Practice\Typing;
use Arab\Progress\Tally;
use Arab\Session;
use Arab\StudyLanguage;
use Arab\View;
use Random\Randomizer;

/**
 * Упражнение «напиши по-арабски». Ответ знает только сервер (в сессии под
 * токеном). Ошибся — разбор по буквам и попытка снова, пока не выйдет или
 * пока не нажата «Сдаться». В счёт и в журнал ответов (прогресс) идёт
 * первая попытка.
 */
final class TypingController extends Controller
{
    private const STATE = 'practice_typing';

    public function show(): void
    {
        $question = $this->currentQuestion();

        if ($this->wantsJson()) {
            $question === null
                ? View::json(['error' => 'В словаре нет слов — нечего набирать.'], 409)
                : View::json(['question' => $question]);
        }

        View::page('practice/typing', $this->studyLang() === StudyLanguage::RU ? 'Напиши по-русски' : 'Напиши по-арабски', [
            'question' => $question,
            'lang' => $this->studyLang(),
        ]);
    }

    public function check(): void
    {
        Session::start();
        $state = $_SESSION[self::STATE] ?? null;

        if (!is_array($state) || !isset($state['token']) || !hash_equals((string) $state['token'], (string) $this->postString('token'))) {
            $this->fail('Этот вопрос уже сменился — вот новый.', 409);
        }

        $pool = $this->entries()->practicePool();
        $target = $this->entries()->find((int) $state['target']);

        if ($target === null) {
            unset($_SESSION[self::STATE]['token']);
            $this->fail('Слово из вопроса удалено — вот новый вопрос.', 409);
        }

        // Уже решён (двойной клик, «назад»): тот же итог, без пересчёта.
        if ($state['solved'] ?? false) {
            $this->solved($target, (bool) $state['gave_up']);
        }

        if ($this->postString('give_up') !== null) {
            $this->recordFirst($state, (int) $target['id'], false);
            $this->finish($target, false, true);
        }

        $typed = (string) $this->postString('typed');
        $lang = $this->studyLang();

        if ($lang === StudyLanguage::RU && Typing::formRu($typed) === '') {
            $this->fail('Набери слово русскими буквами.', 422);
        }

        if ($lang === StudyLanguage::AR && Typing::form($typed) === '') {
            $this->fail('Набери слово арабскими буквами.', 422);
        }

        $_SESSION[self::STATE]['attempts'] = (int) $state['attempts'] + 1;
        $result = Typing::check($typed, Typing::accepted($pool, $target, $lang), $lang);
        $this->recordFirst($state, (int) $target['id'], $result['correct']);

        if ($result['correct']) {
            $this->finish($target, $state['attempts'] === 0 && !($state['hinted'] ?? false), false);
        }

        $_SESSION[self::STATE]['last'] = ['typed' => $typed, 'letters' => $result['letters']];

        if (!$this->wantsJson()) {
            Session::flash('Пока не так — исправь и проверь ещё раз.', 'error');
            View::redirect('/practice/typing');
        }

        View::json([
            'correct' => false,
            'letters' => $result['letters'],
            'attempts' => $_SESSION[self::STATE]['attempts'],
        ]);
    }

    /**
     * Подсказка: ответ на изучаемом языке (word, lang) и звук арабского
     * слова. Только JSON — без JS подсказок нет. Взял подсказку — решённое
     * не идёт в счёт «с первой попытки».
     */
    public function hint(): void
    {
        Session::start();
        $state = $_SESSION[self::STATE] ?? null;

        if (!is_array($state) || !isset($state['token']) || !hash_equals((string) $state['token'], (string) $this->postString('token'))) {
            View::json(['error' => 'Этот вопрос уже сменился.', 'stale' => true], 409);
        }

        $target = $this->entries()->find((int) $state['target'])
            ?? View::json(['error' => 'Слово из вопроса удалено.', 'stale' => true], 409);

        if (!($state['solved'] ?? false)) {
            $_SESSION[self::STATE]['hinted'] = true;
        }

        View::json([
            'word' => $this->studyLang() === StudyLanguage::RU ? $target['translation_ru'] : $target['arabic'],
            'lang' => $this->studyLang(),
            'arabic' => $target['arabic'],
            'audio' => $this->audioUrl($target),
        ]);
    }

    /**
     * В журнал — только первая проверка или «Сдаться» без проверки:
     * исправления после ошибки прогресс не двигают. Подсказка до этого
     * момента — hinted при любом исходе.
     */
    private function recordFirst(array $state, int $entryId, bool $correct): void
    {
        if ($state['recorded'] ?? false) {
            return;
        }

        $this->recordAnswer(
            Typing::CODE,
            $entryId,
            ($state['hinted'] ?? false) ? Tally::HINTED : ($correct ? Tally::CORRECT : Tally::WRONG),
            null,
            isset($state['asked_at']) ? (int) $state['asked_at'] : null,
        );
        // Только после записи: упала база — первая попытка не потеряна, следующая запишется.
        $_SESSION[self::STATE]['recorded'] = true;
    }

    /** Вопрос решён: верно (с первой попытки или нет) или сдался. */
    private function finish(array $target, bool $firstTry, bool $gaveUp): never
    {
        $_SESSION[self::STATE]['solved'] = true;
        $_SESSION[self::STATE]['gave_up'] = $gaveUp;
        $_SESSION[self::STATE]['total'] = (int) ($_SESSION[self::STATE]['total'] ?? 0) + 1;
        $_SESSION[self::STATE]['right'] = (int) ($_SESSION[self::STATE]['right'] ?? 0) + ($firstTry ? 1 : 0);

        $this->solved($target, $gaveUp);
    }

    private function solved(array $target, bool $gaveUp): never
    {
        if (!$this->wantsJson()) {
            Session::flash(
                $gaveUp
                    ? I18n::t('Ответ: {ar} — {ru}', ['ar' => $target['arabic'], 'ru' => $target['translation_ru']])
                    : I18n::t('Верно: {ar} — {ru}', ['ar' => $target['arabic'], 'ru' => $target['translation_ru']]),
                $gaveUp ? 'error' : 'ok',
            );
            View::redirect('/practice/typing');
        }

        View::json([
            'correct' => !$gaveUp,
            'solved' => true,
            'gaveUp' => $gaveUp,
            'hinted' => (bool) ($_SESSION[self::STATE]['hinted'] ?? false),
            'answer_text' => $this->studyLang() === StudyLanguage::RU ? $target['translation_ru'] : $target['arabic'],
            'answer_lang' => $this->studyLang(),
            'arabic' => $target['arabic'],
            'transliteration' => $target['transliteration'],
            ...$this->resultSound($target),
            'entryUrl' => '/entries/' . (int) $target['id'],
            'score' => $this->score(),
        ]);
    }

    /**
     * Вопрос из сессии, пока он не решён; иначе — новый.
     *
     * @return array{token: string, prompt: string, translation_de: ?string, last: ?array, score: array{right: int, total: int}}|null
     */
    private function currentQuestion(): ?array
    {
        Session::start();
        $state = is_array($_SESSION[self::STATE] ?? null) ? $_SESSION[self::STATE] : [];

        // Сменил изучаемый язык — вопрос из сессии был в другую сторону.
        if (isset($state['token']) && !($state['solved'] ?? false) && ($state['lang'] ?? StudyLanguage::AR) === $this->studyLang()) {
            $target = $this->entries()->find((int) $state['target']);
            if ($target !== null) {
                return $this->render($state, $target);
            }
        }

        $pool = $this->entries()->practicePool();
        $random = new Randomizer();
        $plan = $this->practiceOrder(Typing::CODE, $pool, $state['recent'] ?? [], $random);
        $id = Typing::question($plan['order'], $pool, $this->studyLang(), $random)['target'] ?? null;
        $target = $id === null ? null : $this->entries()->find($id);

        if ($target === null) {
            return null;
        }

        $_SESSION[self::STATE] = [
            'token' => bin2hex(random_bytes(8)),
            'lang' => $this->studyLang(),
            'target' => $id,
            'attempts' => 0,
            'solved' => false,
            'gave_up' => false,
            'hinted' => false,
            'recorded' => false,
            'asked_at' => self::nowMs(),
            'last' => null,
            'recent' => Queue::remember($state['recent'] ?? [], $id),
            'right' => (int) ($state['right'] ?? 0),
            'total' => (int) ($state['total'] ?? 0),
        ];

        return $this->render($_SESSION[self::STATE], $target);
    }

    /**
     * Учит арабский — вопрос русский (с немецким переводом), 🔊 у него —
     * подсказка. Учит русский — вопрос арабский, его звук открыт сразу.
     */
    private function render(array $state, array $target): array
    {
        $ru = $this->studyLang() === StudyLanguage::RU;

        return [
            'token' => $state['token'],
            'prompt' => $ru ? $target['arabic'] : $target['translation_ru'],
            'prompt_lang' => StudyLanguage::other($this->studyLang()),
            'prompt_audio' => $ru ? $this->audioUrl($target) : null,
            'translation_de' => $ru ? null : $target['translation_de'],
            'last' => $state['last'] ?? null,
            'score' => ['right' => (int) $state['right'], 'total' => (int) $state['total']],
        ];
    }

    /** @return array{right: int, total: int} */
    private function score(): array
    {
        return [
            'right' => (int) ($_SESSION[self::STATE]['right'] ?? 0),
            'total' => (int) ($_SESSION[self::STATE]['total'] ?? 0),
        ];
    }

    private function fail(string $message, int $code): never
    {
        if ($this->wantsJson()) {
            View::json(['error' => $message, 'stale' => $code === 409], $code);
        }

        Session::flash($message, 'error');
        View::redirect('/practice/typing');
    }
}
