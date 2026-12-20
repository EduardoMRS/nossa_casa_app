<?php

namespace App\Http\Controllers;

use App\Actions\Social\QueuePostSocialPublications;
use App\Enums\CategoryType;
use App\Enums\SocialPlatform;
use App\Models\Form;
use App\Models\Post;
use App\Services\UniqueSlugger;
use App\Traits\ManagesChurchCategories;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PostController extends Controller
{
    use ManagesChurchCategories;

    public function __construct(private readonly UniqueSlugger $slugs) {}

    public function index()
    {
        // Utilizando o local scope "visible" criado no seu model
        $posts = Post::visible()->where('visibility', 'public')->with(['church', 'categories'])->paginate(15)->map(function ($post) {
            $post->localize(relations: ['church', 'categories']);

            return [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'content' => $post->content,
                'published_at' => $post->published_at,
                'expires_at' => $post->expires_at,
                'author_id' => $post->author_id,
                'church_id' => $post->church_id,
                'category' => $post->categories->pluck('name')->join(', '),
                'metrics' => $post->metrics,
                'author' => $post->author_details, // Incluindo os detalhes do autor
                'church' => $post->church,
            ];
        });

        return response()->json($posts);
    }

    public function store(Request $request, QueuePostSocialPublications $queueSocialPublications)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'content' => 'required|string',
            'published_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after:published_at',
            'author_id' => 'nullable|string|exists:users,id',
            'church_id' => 'nullable|string|exists:churches,id',
            'form_id' => 'nullable|string|exists:forms,id',
            'comments_enabled' => 'sometimes|boolean',
            'reactions_enabled' => 'sometimes|boolean',
            'publish_to_app' => 'sometimes|boolean',
            'add_to_gallery' => 'sometimes|boolean',
            'tag_social_category' => 'sometimes|boolean',
            'social_platforms' => 'sometimes|array',
            'social_platforms.*' => ['string', Rule::enum(SocialPlatform::class)],
            'images' => 'sometimes|array|max:10',
            'images.*' => 'image|max:10240',
        ]);

        $validated['author_id'] = $request->user()->id;
        $validated['church_id'] = $this->managedChurchId($request, missingMessage: __('church.membership_post_create_required'));
        $validated['slug'] = $this->slugs->make($validated['title'], 'posts');

        if ($request->has('publish_to_app') && ! $request->boolean('publish_to_app')) {
            $validated['visibility'] = 'social_only';
        }

        $post = Post::create($validated);
        $post->categories()->sync($this->syncChurchCategories($request, CategoryType::POST->value, $validated['church_id']));
        $this->syncRegistrationForm($post, $request->input('form_id'), $validated['church_id']);

        $scheduledAt = isset($validated['published_at']) && $validated['published_at'] !== null
            ? Carbon::parse($validated['published_at'])
            : null;

        $queueSocialPublications->handle(
            user: $request->user(),
            post: $post,
            images: $request->file('images', []),
            addToGallery: $request->boolean('add_to_gallery', true),
            platforms: $request->input('social_platforms', []),
            tagSocialCategory: $request->boolean('tag_social_category', true),
            scheduledAt: $scheduledAt,
        );

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.post_created')]);

            return redirect()->route('posts.index');
        }

        return response()->json($post->load(['medias', 'socialPublications']), 201);
    }

    public function show(string $id)
    {
        $post = Post::where('visibility', 'public')->with(['author', 'church', 'categories', 'medias', 'comments'])->findOrFail($id);
        $post->localize(relations: ['church', 'categories']);

        return response()->json($post);
    }

    public function update(Request $request, string $id)
    {
        $post = Post::where('visibility', 'public')->findOrFail($id);
        $this->ensureChurchAccess($request, $post->church_id);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'slug' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('posts')->ignore($post->id)],
            'content' => 'sometimes|required|string',
            'published_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after:published_at',
            'form_id' => 'sometimes|nullable|string|exists:forms,id',
            'comments_enabled' => 'sometimes|required|boolean',
            'reactions_enabled' => 'sometimes|required|boolean',
        ]);

        $previousContent = $post->content;
        $post->update($validated);
        if (array_key_exists('content', $validated)) {
            app(\App\Support\EditorMediaCleaner::class)->cleanupRemoved($post->church_id, $previousContent, $post->content);
        }
        if ($request->has('category_ids')) {
            $post->categories()->sync($this->syncChurchCategories($request, CategoryType::POST->value, $post->church_id));
        }
        if ($request->has('form_id')) {
            $this->syncRegistrationForm($post, $request->input('form_id'), $post->church_id);
        }

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.post_updated')]);

            return redirect()->route('posts.index');
        }

        return response()->json($post);
    }

    public function destroy(Request $request, string $id)
    {
        $post = Post::where('visibility', 'public')->findOrFail($id);
        $this->ensureChurchAccess($request, $post->church_id);
        $previousContent = $post->content;
        $churchId = $post->church_id;
        $post->delete();
        app(\App\Support\EditorMediaCleaner::class)->cleanupRemoved($churchId, $previousContent, '');

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.post_deleted')]);

            return redirect()->route('posts.index');
        }

        return response()->json(null, 204);
    }

    private function syncRegistrationForm(Post $post, mixed $formId, string $churchId): void
    {
        if ($formId === null || $formId === '') {
            $post->forms()->detach();

            return;
        }

        abort_unless(
            Form::query()->whereKey($formId)->where('church_id', $churchId)->exists(),
            422,
            __('church.selected_form_must_match'),
        );

        $post->forms()->sync([$formId]);
    }
}
