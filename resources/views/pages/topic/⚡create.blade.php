<?php

use App\Enums\AdType;
use App\Livewire\Forms\PollForm;
use App\Models\Area;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Topic;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Attributes\Computed;

new class extends Component
{
    public ?AdType $ad_type = null;

    public string $body;

    public ?Forum $forum = null;

    public int $forum_id = 1;

    public PollForm $poll;

    public bool $subscribe = true;

    public string $title;

    public array $topicAreas = [];

    #[Computed]
    public function areas()
    {
        return Area::all();
    }

    #[Computed]
    public function forums()
    {
        return Forum::query()
            ->listed()
            ->orderBy('position')
            ->get()
            ->filter(fn (Forum $forum): bool => auth()->user()->can('createTopic', $forum))
            ->values();
    }

    public function mount(?Forum $forum = null)
    {
        $this->forum = $forum;

        if ($this->forum) {
            Gate::authorize('createTopic', $this->forum);

            $this->forum_id = $this->forum->id;

            if ($this->forum->is_marketplace) {
                $this->ad_type = AdType::OFFERED;
                $this->topicAreas = array_filter([auth()->user()->area_id]);
            }
        }
    }

    #[Computed]
    public function path(): array
    {
        $path = [];

        if ($this->forum) {
            $path[] = ['label' => $this->forum->name, 'href' => route('forum.show', $this->forum)];
        }

        return $path;
    }

    public function render()
    {
        return $this->view()
            ->title(__('topic/create.title_' . ($this->forum && $this->forum->is_marketplace ? 'ad' : 'topic')));
    }

    public function rules(): array
    {
        $rules = [
            'forum_id' => ['required', Rule::in($this->forums->pluck('id'))],
            'title' => ['required', 'max:255'],
            'topicAreas' => ['nullable', 'array'],
            'topicAreas.*' => ['exists:areas,id'],
            'body' => ['required'],
        ];

        if ($this->forum_id === Forum::MARKETPLACE_ID) {
            $rules['ad_type'] = ['nullable', Rule::enum(AdType::class)];
        }

        return $rules;
    }

    public function addPollOption(): void
    {
        $this->poll->addOption();
        $this->dispatch('poll-option-added');
    }

    public function removePollOption(string $id): void
    {
        $this->poll->removeOption($id);
    }

    public function reorderPollOptions(string $id, int $position): void
    {
        $this->poll->reorderOptions($id, $position);
    }

    public function submit()
    {
        $this->validate();

        // Create Topic
        $topic = Topic::create([
            'forum_id' => $this->forum_id,
            'user_id' => auth()->id(),
            'ad_type' => $this->forum_id === Forum::MARKETPLACE_ID ? $this->ad_type : null,
            'title' => $this->title,
        ]);

        if (!empty($this->topicAreas)) {
            // Attach Areas to Topic
            $topic->areas()->sync($this->topicAreas);
        }

        // Create Post
        Post::create([
            'topic_id' => $topic->id,
            'user_id' => auth()->id(),
            'body' => $this->body,
        ]);

        if ($this->poll->active) {
            $this->poll->saveNew($topic);
        }

        $topic->trackedByUsers()->syncWithoutDetaching([
            auth()->id() => ['is_subscribed' => $this->subscribe],
        ]);

        $forum = $this->forum ?? Forum::find($this->forum_id);
        $this->redirect(route('topic.show', [$forum, $topic]));
    }
};
?>

@auth
    @push('scripts.auth')
        @vite(['resources/js/auth.js'])
    @endpush
@endauth

<div>
    <x-header
        :path="$this->path"
        :title="__('topic/create.title_' . ($forum && $forum->is_marketplace ? 'ad' : 'topic'))"
    />
    <div class="wrapper">
        <div class="sidebarLayout">
            <div class="sidebarLayout__main panel panel--padded">
                <form wire:submit="submit">
                    <div class="flex flex-col flex-gap-xl">
                        <div class="flex flex-col flex-gap-m">
                            <x-field :label="__('topic/form.title.label')" model="title">
                                <x-input.text large model="title" required />
                            </x-field>
                            <div class="flex flex-col flex-gap-m l:flex-gap-m l:flex-row">
                                <x-field
                                    class="flex-flex"
                                    :label="__('topic/form.forum.label')"
                                    model="forum_id"
                                >
                                    <x-input.select
                                        model="forum_id"
                                        :options="$this->forums->pluck('name', 'id')"
                                        :placeholder="__('topic/form.forum.placeholder')"
                                        required
                                    />
                                </x-field>
                                <x-field
                                    class="flex-flex"
                                    :label="__('topic/form.topic_areas.label')"
                                    model="topicAreas"
                                >
                                    <x-input.multi-select
                                        model="topicAreas"
                                        :options="$this->areas"
                                        :placeholder="__('topic/form.topic_areas.placeholder')"
                                    />
                                </x-field>
                            </div>
                            <x-field :label="__('topic/form.ad_type.label')" model="ad_type" x-cloak x-show="$wire.forum_id == 2">
                                <div class="flex flex-gap-m">
                                    @foreach (AdType::options() as $value => $label)
                                        <x-input.option
                                            :label="$label"
                                            model="ad_type"
                                            name="ad_type"
                                            type="radio"
                                            :value="$value"
                                        />
                                    @endforeach
                                    @if (auth()->id() == 1)
                                        <x-input.option
                                            :label="__('topic/form.ad_type.null')"
                                            model="ad_type"
                                            name="ad_type"
                                            type="radio"
                                            value=""
                                        />
                                    @endif
                                </div>
                            </x-field>
                            <x-field :label="__('topic/form.body.label')" model="body">
                                <x-editor model="body" required />
                            </x-field>
                            <div>
                                @unless ($forum && $forum->is_marketplace)
                                    <div x-cloak x-show="$wire.forum_id != 2">
                                        <x-poll-editor :form="$this->poll" show-toggle />
                                    </div>
                                @endunless
                                <x-input.toggle :label="__('topic/form.subscribe.label')" wire:model.live="subscribe" />
                            </div>
                        </div>
                        <div class="flex flex-align-center flex-gap-m">
                            <x-btn primary submit>@lang('ui.post')</x-btn>
                            @if ($this->forum)
                                <x-btn text href="{{ route('forum.show', $this->forum) }}">@lang('ui.cancel')</x-btn>
                            @else
                                <x-btn text href="{{ route('home') }}">@lang('ui.cancel')</x-btn>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
            <aside class="sidebarLayout__side">
                <section class="sidebarLayout__section">
                    <h2 class="sidebarLayout__title">@lang('topic/create.tips.title')</h2>
                    <ul class="sidebarLayout__list sidebarLayout__list--divided">
                        @foreach (__('topic/create.tips.items') as $tip)
                            <li class="sidebarLayout__tip">
                                <b>{{ $tip['title'] }}.</b> {{ $tip['text'] }}
                            </li>
                        @endforeach
                    </ul>
                </section>
            </aside>
        </div>
    </div>
</div>
