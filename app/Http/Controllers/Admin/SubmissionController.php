<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Event;
use App\Models\ProductSubmission;
use App\Models\Tenant;
use App\Services\SubmissionService;
use Illuminate\Http\Request;

/** Validasi pengajuan produk baru & tambah stok dari kasir tenant/dosen. */
class SubmissionController extends Controller
{
    public function __construct(private SubmissionService $service)
    {
    }

    public function index(Request $request)
    {
        $status = array_key_exists((string) $request->status, ProductSubmission::STATUSES) ? $request->status
            : ($request->status === 'all' ? null : ProductSubmission::PENDING);

        $submissions = ProductSubmission::with(['event:id,name,code,status', 'tenant:id,name,code', 'submitter:id,name', 'eventProduct.product', 'reviewer:id,name'])
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->event, fn ($q, $e) => $q->where('event_id', $e))
            ->when($request->tenant, fn ($q, $t) => $q->where('tenant_id', $t))
            ->orderByRaw("status = 'pending' DESC")
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.submissions.index', [
            'submissions' => $submissions,
            'status' => $status ?? 'all',
            'counts' => ProductSubmission::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'events' => Event::orderByDesc('start_date')->get(['id', 'name']),
            'tenants' => Tenant::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(ProductSubmission $submission)
    {
        $submission->load(['event', 'tenant', 'submitter', 'reviewer', 'category', 'eventProduct.product', 'product']);

        return view('admin.submissions.show', [
            'submission' => $submission,
            'categories' => Category::where('is_active', true)->orWhere('id', $submission->category_id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function approve(Request $request, ProductSubmission $submission)
    {
        $rules = [
            'quantity' => ['required', 'integer', 'min:'.($submission->isNew() ? 0 : 1), 'max:100000'],
            'review_note' => ['nullable', 'string', 'max:500'],
        ];
        if ($submission->isNew()) {
            $rules += [
                'name' => ['required', 'string', 'max:150'],
                'category_id' => ['nullable', 'exists:categories,id'],
                'unit' => ['required', 'string', 'max:30'],
                'selling_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            ];
        }
        $data = $request->validate($rules, [], ['quantity' => 'jumlah stok', 'selling_price' => 'harga jual', 'name' => 'nama produk']);

        $sub = $this->service->approve($submission, $request->user(), $data);

        return redirect()->route('admin.submissions.index')
            ->with('success', "Pengajuan disetujui: {$sub->productName()} kini tersedia di kasir ({$sub->quantity} stok).");
    }

    public function reject(Request $request, ProductSubmission $submission)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'alasan penolakan']);

        $this->service->reject($submission, $request->user(), $data['reason']);

        return redirect()->route('admin.submissions.index')->with('success', 'Pengajuan ditolak.');
    }
}
