<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Practice\Choice;
use Arab\Practice\Queue;
use Arab\Progress\Tally;
use Arab\Session;
use Arab\StudyLanguage;
use Arab\View;
use Random\Randomizer;

/**
 * Упражнения. Верный ответ знает только сервер: он лежит в сессии, в
 * страницу уходят лишь варианты. Первый ответ на вопрос пишется в журнал
 * и двигает прогресс (recordAnswer); загаданное — по прогрессу
 * (practiceOrder).
 */
final class PracticeController extends Controller
{
    private const STATE = 'practice_choice';

    public function index(): void
    {
        View::page('practice/index', 'Практика', [
            'words' => count($this->entries()->practicePool()),
            'minimum' => Choice::OPTIONS,
            'lang' => $this->studyLang(),
        ]);
    }

    /** Текущий вопрос; на уже отвеченный — следующий. JSON — для «Дальше» без перезагрузки. */
    public function choice(): void
    {
        $question = $this->currentQuestion();

        if ($this->wantsJson()) {
            $question === null
                ? View::json(['error' => I18n::t('В словаре меньше {n} разных слов — не из чего выбирать.', ['n' => Choice::OPTIONS])], 409)
                : View::json(['question' => $question]);
        }

        View::page('practice/choice', 'Выбери перевод', [
            'question' => $question,
            'minimum' => Choice::OPTIONS,
            'lang' => $this->studyLang(),
        ]);
    }

    public function answer(): void
    {
        Session::start();
        $state = $_SESSION[self::STATE] ?? null;
        $token = $this->postString('token');
        $chosen = (int) ($this->postString('answer') ?? 0);

        if (!is_array($state) || !isset($state['token']) || !hash_equals((string) $state['token'], (string) $token)) {
            $this->fail('Этот вопрос уже сменился — вот новый.', 409);
        }

        if (!in_array($chosen, $state['options'], true)) {
            $this->fail('Такого варианта в вопросе нет.', 422);
        }

        $options = $this->entries()->findMany($state['options']);
        $target = null;
        foreach ($options as $option) {
            if ((int) $option['id'] === $state['target']) {
                $target = $option;
            }
        }

        if ($target === null) {
            unset($_SESSION[self::STATE]['token']);
            $this->fail('Слово из вопроса удалено — вот новый вопрос.', 409);
        }

        $correct = $chosen === $state['target'];

        // Повторная отправка того же ответа (двойной клик, «назад») не считается дважды.
        if (($state['answered'] ?? null) === null) {
            $result = ($state['hinted'] ?? false) ? Tally::HINTED : ($correct ? Tally::CORRECT : Tally::WRONG);
            // Спутанным считается только неверный ответ без подсказки; выбранное
            // слово могли удалить, пока вопрос был открыт, — тогда без него.
            $chosenExists = in_array($chosen, array_map(static fn(array $o): int => (int) $o['id'], $options), true);
            $this->recordAnswer(
                Choice::CODE,
                (int) $target['id'],
                $result,
                $result === Tally::WRONG && $chosenExists ? $chosen : null,
                isset($state['asked_at']) ? (int) $state['asked_at'] : null,
            );
            $_SESSION[self::STATE]['answered'] = $chosen;
            $_SESSION[self::STATE]['total'] = (int) ($state['total'] ?? 0) + 1;
            $_SESSION[self::STATE]['right'] = (int) ($state['right'] ?? 0) + ($correct && !($state['hinted'] ?? false) ? 1 : 0);
        } else {
            $chosen = (int) $state['answered'];
            $correct = $chosen === $state['target'];
        }

        if (!$this->wantsJson()) {
            Session::flash(
                $correct
                    ? I18n::t('Верно: {ar} — {ru}', ['ar' => $target['arabic'], 'ru' => $target['translation_ru']])
                    : I18n::t('Неверно. Правильно: {ar} — {ru}', ['ar' => $target['arabic'], 'ru' => $target['translation_ru']]),
                $correct ? 'ok' : 'error',
            );
            View::redirect('/practice/choice');
        }

        View::json([
            'correct' => $correct,
            'hinted' => (bool) ($state['hinted'] ?? false),
            'chosen' => $chosen,
            'answer' => (int) $target['id'],
            'arabic' => $target['arabic'],
            'transliteration' => $target['transliteration'],
            ...$this->resultSound($target),
            'entryUrl' => '/entries/' . (int) $target['id'],
            // Под каждым вариантом — его перевод на язык вопроса.
            'glosses' => array_map(fn(array $o): array => [
                'id' => (int) $o['id'],
                'text' => $this->studyLang() === StudyLanguage::RU ? $o['arabic'] : $o['translation_ru'],
            ], $options),
            'glosses_lang' => StudyLanguage::other($this->studyLang()),
            'score' => $this->score(),
        ]);
    }

    /**
     * Подсказка — звук загаданного слова (и само слово, для голоса браузера).
     * Только JSON: без JS кнопки нет. Взял подсказку — верный ответ
     * засчитывается, но в счёт «верно» не идёт.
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

        if (($state['answered'] ?? null) === null) {
            $_SESSION[self::STATE]['hinted'] = true;
        }

        View::json(['arabic' => $target['arabic'], 'audio' => $this->audioUrl($target)]);
    }

    /**
     * Вопрос из сессии, пока на него не ответили; иначе — новый.
     *
     * @return array{token: string, prompt: string, prompt_lang: string, prompt_audio: ?string, translation_de: ?string, options: list<array{id: int, text: string}>, options_lang: string, score: array{right: int, total: int}}|null
     */
    private function currentQuestion(): ?array
    {
        Session::start();
        $state = is_array($_SESSION[self::STATE] ?? null) ? $_SESSION[self::STATE] : [];

        // Сменил изучаемый язык — вопрос из сессии был в другую сторону.
        if (isset($state['token']) && ($state['answered'] ?? null) === null && ($state['lang'] ?? StudyLanguage::AR) === $this->studyLang()) {
            $question = $this->render($state);
            if ($question !== null) {
                return $question;
            }
        }

        $pool = $this->entries()->practicePool();
        $random = new Randomizer();
        $plan = $this->practiceOrder(Choice::CODE, $pool, $state['recent'] ?? [], $random);
        $built = Choice::question($plan['order'], $pool, $this->studyLang(), $random, $plan['confused']);

        if ($built === null) {
            return null;
        }

        $_SESSION[self::STATE] = [
            'token' => bin2hex(random_bytes(8)),
            'lang' => $this->studyLang(),
            'target' => $built['target'],
            'options' => $built['options'],
            'answered' => null,
            'hinted' => false,
            'asked_at' => self::nowMs(),
            'recent' => Queue::remember($state['recent'] ?? [], $built['target']),
            'right' => (int) ($state['right'] ?? 0),
            'total' => (int) ($state['total'] ?? 0),
        ];

        return $this->render($_SESSION[self::STATE]);
    }

    /** null — слово из вопроса успели удалить. */
    private function render(array $state): ?array
    {
        $options = $this->entries()->findMany($state['options']);

        if (count($options) !== count($state['options'])) {
            return null;
        }

        $target = array_values(array_filter($options, static fn(array $o): bool => (int) $o['id'] === $state['target']))[0];

        // Учит арабский — русское слово и арабские варианты, 🔊 у слова —
        // подсказка. Учит русский — наоборот, звук арабского слова открыт.
        $ru = $this->studyLang() === StudyLanguage::RU;

        return [
            'token' => $state['token'],
            'prompt' => $ru ? $target['arabic'] : $target['translation_ru'],
            'prompt_lang' => StudyLanguage::other($this->studyLang()),
            'prompt_audio' => $ru ? $this->audioUrl($target) : null,
            'translation_de' => $ru ? null : $target['translation_de'],
            'options' => array_map(static fn(array $o): array => ['id' => (int) $o['id'], 'text' => $ru ? $o['translation_ru'] : $o['arabic']], $options),
            'options_lang' => $this->studyLang(),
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
        View::redirect('/practice/choice');
    }
}
