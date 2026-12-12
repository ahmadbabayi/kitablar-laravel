<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Services\Admin\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = is_string($status) && in_array($status, ContactMessage::STATUSES, true) ? $status : null;

        $query = ContactMessage::query();

        if ($status !== null) {
            $query->where('status', $status);
        }

        $search = $request->query('q');
        $search = is_string($search) ? trim($search) : '';

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $pattern = '%'.$escaped.'%';

            $query->where(function ($builder) use ($pattern): void {
                $builder->whereRaw("sender_name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("body LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $messages = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->appends($request->query());

        return view('admin.messages.index', [
            'messages' => $messages,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(ContactMessage $message): View
    {
        return view('admin.messages.show', ['message' => $message]);
    }

    public function markRead(ContactMessage $message): RedirectResponse
    {
        $message->markRead();

        return back()->with('status', 'Message marked read.');
    }

    public function markUnread(ContactMessage $message): RedirectResponse
    {
        $message->markUnread();

        return back()->with('status', 'Message marked unread.');
    }

    public function note(Request $request, ContactMessage $message): RedirectResponse
    {
        $data = $request->validate([
            'internal_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $message->update(['internal_note' => $data['internal_note'] ?? null]);

        return back()->with('status', 'Internal note saved.');
    }

    public function archive(ContactMessage $message): RedirectResponse
    {
        $message->archive();
        $this->audit->record('message.archived', $message);

        return back()->with('status', 'Message archived. It remains available under the archived filter.');
    }

    public function restore(ContactMessage $message): RedirectResponse
    {
        $message->restoreFromArchive();
        $this->audit->record('message.restored', $message);

        return back()->with('status', 'Message restored to the unread inbox.');
    }

    public function confirmDelete(ContactMessage $message): View
    {
        return view('admin.messages.delete', ['message' => $message]);
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $this->audit->record('message.deleted', $message);
        $message->delete();

        return redirect()
            ->route('admin.messages.index')
            ->with('status', 'Message permanently deleted.');
    }
}
