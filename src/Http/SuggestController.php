<?php

declare(strict_types=1);

namespace Arab\Http;

use Arab\I18n;
use Arab\Config;
use Arab\Suggest\Gemini;
use Arab\Suggest\Quota;
use Arab\Suggest\SuggestException;
use Arab\Suggest\Suggester;
use Arab\View;

final class SuggestController extends Controller
{
    public function suggest(): void
    {
        $key = Config::geminiApiKey() ?? View::json(['error' => 'Автозаполнение не настроено.'], 503);

        if (!(new Quota($this->pdo))->take($this->userId, Config::suggestDailyLimit(), date('Y-m-d'))) {
            View::json(['error' => I18n::t('Лимит автозаполнений на сегодня исчерпан ({n}).', ['n' => Config::suggestDailyLimit()])], 429);
        }

        $kind = $this->postString('kind') === 'phrase' ? 'phrase' : 'word';
        $suggester = new Suggester(new Gemini($key, Config::geminiModels()));

        try {
            $result = $suggester->suggest(
                $this->postString('arabic'),
                $this->postString('translation_ru'),
                $kind,
                $this->categories()->all($this->owner),
                $this->variants()->dialects(),
            );
        } catch (SuggestException $e) {
            View::json(['error' => $e->getMessage()], 502);
        }

        View::json(['suggestion' => $result]);
    }
}
