<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\Audio\AudioException;
use Arab\Config;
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
                $this->owner,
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
        $entryId = $this->recordings()->delete($this->owner, $id) ?? View::error(404, 'Такой записи нет.');

        Session::flash('Запись удалена.');
        View::redirect('/entries/' . $entryId . '#recordings');
    }

    /** Синтезированный звук по ключу кэша. Кэш общий, в словарь не пишет. */
    public function playTts(string $key): void
    {
        $row = $this->tts()->find($key) ?? View::error(404, 'Звука нет.');
        $this->tts()->touch($key, time());
        $this->send($row['path'], $this->tts()->absolutePath($row));
    }

    /**
     * Отдача файла после проверки владельца. В Docker файл отдаёт nginx
     * (X-Accel-Redirect → internal location /_audio/): он умеет Range, без
     * которого Safari не играет звук. Путь в базе — случайное имя, файл
     * неизменяем, поэтому кешируется навсегда.
     */
    public function play(int $id): void
    {
        $recording = $this->recordings()->find($this->owner, $id) ?? View::error(404, 'Такой записи нет.');
        $this->send($recording['path'], $this->recordings()->absolutePath($recording));
    }

    private function send(string $relative, string $file): never
    {
        header('Content-Type: audio/mpeg');
        header('Cache-Control: private, max-age=31536000, immutable');

        if (Config::xAccel()) {
            header('X-Accel-Redirect: /_audio/' . $relative);

            exit;
        }

        if (!is_file($file)) {
            View::error(404, 'Файла записи нет.');
        }

        header('Content-Length: ' . filesize($file));
        readfile($file);

        exit;
    }
}
