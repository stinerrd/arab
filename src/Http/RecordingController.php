<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\AudioException;
use Arab\Audio\AudioResponse;
use Arab\Session;
use Arab\Text;
use Arab\View;

final class RecordingController extends Controller
{
    /**
     * Загрузка файла из формы или записи с микрофона (fetch с
     * Accept: application/json — тогда ответ JSON, а не редирект).
     */
    public function create(int $entryId): void
    {
        $file = $_FILES['audio'] ?? null;
        $back = '/entries/' . $entryId . '#recordings';

        try {
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new AudioException(match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл слишком большой.',
                    UPLOAD_ERR_NO_FILE => 'Выбери файл или запиши звук.',
                    default => 'Файл не загрузился, попробуй ещё раз.',
                });
            }

            $target = $this->postString('target') ?? 'arabic';
            $variantId = null;

            if (str_starts_with($target, 'variant:')) {
                $variantId = (int) substr($target, 8);
                $target = 'variant';
            }

            $this->recordings()->add(
                $entryId,
                $target,
                $variantId,
                (string) $file['tmp_name'],
                Text::nullable($this->postString('source')),
                Text::nullable($this->postString('note')),
                time(),
            );
        } catch (AudioException $e) {
            if ($this->wantsJson()) {
                View::json(['error' => $e->getMessage()], 422);
            }

            Session::flash($e->getMessage(), 'error');
            View::redirect($back);
        }

        if ($this->wantsJson()) {
            Session::flash('Запись добавлена.');
            View::json(['ok' => true, 'redirect' => $back]);
        }

        Session::flash('Запись добавлена.');
        View::redirect($back);
    }

    public function delete(int $id): void
    {
        $entryId = $this->recordings()->delete($id) ?? View::error(404, 'Такой записи нет.');

        Session::flash('Запись удалена.');
        View::redirect('/entries/' . $entryId . '#recordings');
    }

    /** Синтезированный звук по ключу кэша. Кэш общий, в словарь не пишет. */
    public function playTts(string $key): void
    {
        $audio = $this->tts()->audio($key) ?? View::error(404, 'Звука нет.');
        $this->tts()->touch($key, time());
        $this->send($audio, $key);
    }

    /** Запись носителя. Словарь общий — слушать может любой вошедший. */
    public function play(int $id): void
    {
        $audio = $this->recordings()->audio($id) ?? View::error(404, 'Такой записи нет.');
        $this->send($audio, 'rec-' . $id);
    }

    /** Звук из базы с Range, ETag и кешем на год (AudioResponse). */
    private function send(string $audio, string $etag): never
    {
        $plan = AudioResponse::plan(
            strlen($audio),
            $etag,
            self::header('HTTP_RANGE'),
            self::header('HTTP_IF_RANGE'),
            self::header('HTTP_IF_NONE_MATCH'),
        );

        // Сессия могла выставить no-cache: кеш здесь решает Cache-Control.
        header_remove('Pragma');
        header_remove('Expires');
        http_response_code($plan['status']);
        foreach ($plan['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($plan['length'] > 0 && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            echo substr($audio, $plan['offset'], $plan['length']);
        }

        exit;
    }

    private static function header(string $name): ?string
    {
        $value = $_SERVER[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
