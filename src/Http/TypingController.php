<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Practice\Queue;
use Arab\Practice\Typing;
use Arab\Session;
use Arab\View;
use Random\Randomizer;

/**
 * Упражнение «напиши по-арабски». Ответ знает только сервер (в сессии под
 * токеном). Ошибся — разбор по буквам и попытка снова, пока не выйдет или
 * пока не нажата «Сдаться». В счёт идёт первая попытка.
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

        View::page('practice/typing', 'Напиши по-арабски', ['question' => $question]);
    }

    public function check(): void
    {
        Session::start();
        $state = $_SESSION[self::STATE] ?? null;

        if (!is_array($state) || !isset($state['token']) || !hash_equals((string) $state['token'], (string) $this->postString('token'))) {
            $this->fail('Этот вопрос уже сменился — вот новый.', 409);
        }

        $pool = $this->entries()->practicePool($this->owner);
        $target = $this->entries()->find($this->owner, (int) $state['target']);

        if ($target === null) {
            unset($_SESSION[self::STATE]['token']);
            $this->fail('Слово из вопроса удалено — вот новый вопрос.', 409);
        }

        // Уже решён (двойной клик, «назад»): тот же итог, без пересчёта.
        if ($state['solved'] ?? false) {
            $this->solved($target, (bool) $state['gave_up']);
        }

        if ($this->postString('give_up') !== null) {
            $this->finish($target, false, true);
        }

        $typed = (string) $this->postString('typed');

        if (Typing::form($typed) === '') {
            $this->fail('Набери слово арабскими буквами.', 422);
        }

        $_SESSION[self::STATE]['attempts'] = (int) $state['attempts'] + 1;
        $result = Typing::check($typed, Typing::accepted($pool, $target));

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
     * Подсказка: загаданное слово по-арабски и его звук. Только JSON — без
     * JS подсказок нет. Взял подсказку — решённое не идёт в счёт «с первой
     * попытки».
     */
    public function hint(): void
    {
        Session::start();
        $state = $_SESSION[self::STATE] ?? null;

        if (!is_array($state) || !isset($state['token']) || !hash_equals((string) $state['token'], (string) $this->postString('token'))) {
            View::json(['error' => 'Этот вопрос уже сменился.', 'stale' => true], 409);
        }

        $target = $this->entries()->find($this->owner, (int) $state['target'])
            ?? View::json(['error' => 'Слово из вопроса удалено.', 'stale' => true], 409);

        if (!($state['solved'] ?? false)) {
            $_SESSION[self::STATE]['hinted'] = true;
        }

        View::json(['arabic' => $target['arabic'], 'audio' => $this->audioUrl($target)]);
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
            'arabic' => $target['arabic'],
            'transliteration' => $target['transliteration'],
            'audio' => $this->audioUrl($target),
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

        if (isset($state['token']) && !($state['solved'] ?? false)) {
            $target = $this->entries()->find($this->owner, (int) $state['target']);
            if ($target !== null) {
                return $this->render($state, $target);
            }
        }

        $id = Typing::pick($this->entries()->practicePool($this->owner), $state['recent'] ?? [], new Randomizer());
        $target = $id === null ? null : $this->entries()->find($this->owner, $id);

        if ($target === null) {
            return null;
        }

        $_SESSION[self::STATE] = [
            'token' => bin2hex(random_bytes(8)),
            'target' => $id,
            'attempts' => 0,
            'solved' => false,
            'gave_up' => false,
            'hinted' => false,
            'last' => null,
            'recent' => Queue::remember($state['recent'] ?? [], $id),
            'right' => (int) ($state['right'] ?? 0),
            'total' => (int) ($state['total'] ?? 0),
        ];

        return $this->render($_SESSION[self::STATE], $target);
    }

    private function render(array $state, array $target): array
    {
        return [
            'token' => $state['token'],
            'prompt' => $target['translation_ru'],
            'translation_de' => $target['translation_de'],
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
