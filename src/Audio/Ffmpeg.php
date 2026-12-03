<?php

declare(strict_types=1);

namespace Arab\Audio;

use Arab\I18n;
use RuntimeException;

/**
 * Приведение звука к одному виду: mp3 моно 44.1 кГц, громкость по EBU R128,
 * тишина по краям обрезана. ffmpeg вызывается массивом аргументов, без
 * оболочки: имя файла не может стать командой.
 */
final class Ffmpeg
{
    public const MAX_SECONDS = 60;

    /** Обрезка тишины с начала, затем — переворот, то же с конца, переворот обратно. */
    private const FILTER = 'silenceremove=start_periods=1:start_threshold=-45dB:start_silence=0.1,'
        . 'areverse,silenceremove=start_periods=1:start_threshold=-45dB:start_silence=0.15,areverse,'
        . 'loudnorm=I=-16:TP=-1.5:LRA=11';

    public function __construct(
        private readonly string $ffmpeg = 'ffmpeg',
        private readonly string $ffprobe = 'ffprobe',
    ) {
    }

    /**
     * Длительность в миллисекундах; null — в заголовке её нет (так пишет
     * MediaRecorder в Chrome: webm без длительности).
     *
     * @throws AudioException если файл не звук
     */
    public function probeDurationMs(string $file): ?int
    {
        [$code, $out] = $this->run([
            $this->ffprobe, '-v', 'error', '-select_streams', 'a:0',
            '-show_entries', 'stream=codec_type:format=duration', '-of', 'json', $file,
        ]);

        $data = json_decode($out, true);

        if ($code !== 0 || !is_array($data) || ($data['streams'][0]['codec_type'] ?? null) !== 'audio') {
            throw new AudioException('Это не похоже на звуковой файл.');
        }

        $seconds = (float) ($data['format']['duration'] ?? 0);

        return $seconds > 0 ? (int) round($seconds * 1000) : null;
    }

    /**
     * Длина проверяется по готовому mp3, а не по входу: у записи с микрофона
     * длительности в заголовке может не быть. `-t` не даёт ffmpeg молоть
     * часовой файл ради отказа.
     *
     * @return int длительность результата, мс
     * @throws AudioException
     */
    public function toMp3(string $input, string $output): int
    {
        $this->probeDurationMs($input);

        [$code, $out] = $this->run([
            $this->ffmpeg, '-hide_banner', '-loglevel', 'error', '-nostdin', '-y',
            '-t', (string) (self::MAX_SECONDS * 2),
            '-i', $input, '-vn', '-map', '0:a:0',
            '-af', self::FILTER,
            '-ac', '1', '-ar', '44100', '-c:a', 'libmp3lame', '-b:a', '64k',
            '-map_metadata', '-1',
            $output,
        ]);

        if ($code !== 0 || !is_file($output) || filesize($output) === 0) {
            @unlink($output);
            error_log('arab: ffmpeg: ' . mb_substr($out, 0, 500));

            throw new AudioException('Не удалось обработать запись.');
        }

        $duration = $this->probeDurationMs($output);

        if ($duration === null || $duration > self::MAX_SECONDS * 1000) {
            @unlink($output);

            throw new AudioException($duration === null
                ? 'Не удалось определить длительность записи.'
                : I18n::t('Запись длиннее {n} секунд — для слова или фразы это слишком много.', ['n' => self::MAX_SECONDS]));
        }

        return $duration;
    }

    /**
     * @param list<string> $command
     * @return array{int, string}
     */
    private function run(array $command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new RuntimeException('Не запускается ' . $command[0]);
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout . $stderr];
    }
}
