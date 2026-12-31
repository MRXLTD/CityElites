<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\About;
use App\Domain\Identity\Languages;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Your profile → About: the line under the name and the About tab. */
class AboutController extends Controller
{
    /**
     * My About page
     *
     * What the member wrote, with everything there is to choose from:
     * `questions` (up to `max_answers` of them) and `choices` for Good to know.
     * `hours` (brands) are the seven days, 1 = Monday; `opens` null = closed.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request->user()));
    }

    /**
     * Change my About page
     *
     * Every part is optional and replaces that part as a whole: `intro`,
     * `answers`, `details`, `hours`, `links`, `more`. Empty ones go. A link may
     * leave out https://. `languages` (brands) are codes of the list, for service
     * and team alike; they become the fact "Languages" of Good to know.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(About::questions($user) !== [], 422, w('This account has no profile.'));
        $data = $request->validate([
            'intro' => ['sometimes', 'nullable', 'string', 'max:'.About::INTRO],
            'answers' => ['sometimes', 'nullable', 'array', 'max:'.About::ANSWERS],
            'answers.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys(About::questions($user)))],
            'answers.*.answer' => ['nullable', 'string', 'max:'.About::ANSWER],
            'details' => ['sometimes', 'nullable', 'array', 'max:20'],
            'details.*.key' => ['required', 'string', 'distinct', Rule::in(array_keys(About::details($user)))],
            'details.*.value' => ['nullable', 'string', 'max:'.About::DETAIL],
            'languages' => [Rule::excludeIf($user->account_type !== 'brand'), 'sometimes', 'nullable', 'array', 'max:'.Languages::MAX],
            'languages.*' => ['string', 'distinct', Rule::in(array_keys(Languages::NAMES))],
            'hours' => [Rule::excludeIf($user->account_type !== 'brand'), 'sometimes', 'nullable', 'array', 'max:7'],
            'hours.*.day' => ['required', 'integer', 'between:1,7', 'distinct'],
            'hours.*.opens' => ['nullable', 'date_format:H:i'],
            'hours.*.closes' => ['nullable', 'date_format:H:i'],
            'links' => ['sometimes', 'nullable', 'array', 'max:'.About::LINKS],
            'links.*.name' => ['nullable', 'string', 'max:40'],
            'links.*.url' => ['required', 'string', 'max:300'],
            'more' => ['sometimes', 'nullable', 'string', 'max:'.About::MORE],
        ]);
        foreach ($data['links'] ?? [] as $i => $link) {
            $data['links'][$i]['url'] = About::url($link['url']) ?? throw ValidationException::withMessages(["links.{$i}.url" => w('This isn’t a web address.')]);
        }
        About::save($user, $data);

        return response()->json($this->payload($user));
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        $about = About::of($user);

        return [
            'intro' => $about->intro === null ? null : (string) $about->intro,
            'answers' => About::answers($user, $about),
            'details' => About::facts($user, $about),
            /** @var list<string> A brand's, as codes. */
            'languages' => $user->account_type === 'brand' ? Languages::read((string) ($about->details['languages'] ?? '')) : [],
            /** @var list<array{code: string, name: string}> What a brand may choose from. */
            'language_choices' => $user->account_type === 'brand' ? Languages::choices() : [],
            'max_languages' => Languages::MAX,
            'hours' => About::week($about),
            'links' => About::links($about),
            'more' => $about->more === null ? null : (string) $about->more,
            'questions' => self::questions($user),
            'choices' => self::choices($user),
            /** Opening hours are for brands. */
            'has_hours' => $user->account_type === 'brand',
            'max_intro' => About::INTRO,
            'max_answers' => About::ANSWERS,
            'max_answer' => About::ANSWER,
            'max_detail' => About::DETAIL,
            'max_links' => About::LINKS,
            'max_more' => About::MORE,
        ];
    }

    /** @return list<array{key: string, question: string}> */
    private static function questions(User $user): array
    {
        $list = [];
        foreach (About::questions($user) as $key => $question) {
            $list[] = ['key' => $key, 'question' => $question];
        }

        return $list;
    }

    /** @return list<array{key: string, label: string, example: string}> */
    private static function choices(User $user): array
    {
        $list = [];
        foreach (About::details($user) as $key => [$label, $example]) {
            $list[] = ['key' => $key, 'label' => $label, 'example' => $example];
        }

        return $list;
    }
}
