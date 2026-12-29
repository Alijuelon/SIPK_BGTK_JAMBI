<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OutgoingMailController
{
    public function index(Request $request): Response
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'doc_type' => trim((string) $request->query('doc_type', '')),
        ];
        $matchText = function ($query, array $columns) use ($filters) {
            if ($filters['q'] === '') {
                return;
            }
            $like = '%'.$filters['q'].'%';
            $query->where(fn ($inner) => collect($columns)->each(fn ($column, $index) => $index === 0
                ? $inner->where($column, 'like', $like)
                : $inner->orWhere($column, 'like', $like)));
        };

        $docTypes = DB::table('tte_documents')
            ->pluck('doc_type')
            ->merge(DB::table('outgoing_mail_registers')->pluck('doc_type'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $registers = DB::table('outgoing_mail_registers')
            ->leftJoin('activities', 'activities.id', '=', 'outgoing_mail_registers.activity_id')
            ->leftJoin('users', 'users.id', '=', 'outgoing_mail_registers.registered_by')
            ->leftJoin('tte_documents', 'tte_documents.id', '=', 'outgoing_mail_registers.tte_document_id')
            ->when($filters['doc_type'] !== '', fn ($query) => $query->where('outgoing_mail_registers.doc_type', $filters['doc_type']))
            ->where(function ($query) use ($filters, $matchText) {
                $matchText($query, [
                    'outgoing_mail_registers.number',
                    'outgoing_mail_registers.subject',
                    'outgoing_mail_registers.recipient',
                    'activities.title',
                ]);
            })
            ->orderByDesc('outgoing_mail_registers.year')
            ->orderByDesc('outgoing_mail_registers.sequence')
            ->limit(200)
            ->get([
                'outgoing_mail_registers.id',
                'outgoing_mail_registers.doc_type',
                'outgoing_mail_registers.year',
                'outgoing_mail_registers.sequence',
                'outgoing_mail_registers.number',
                'outgoing_mail_registers.subject',
                'outgoing_mail_registers.recipient',
                'outgoing_mail_registers.registered_at',
                'activities.title as activity_title',
                'users.name as registered_by_name',
                'tte_documents.tte_status',
                'tte_documents.distributed_at',
            ]);

        $pending = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.tte_status', 'draft')
            ->when($filters['doc_type'] !== '', fn ($query) => $query->where('tte_documents.doc_type', $filters['doc_type']))
            ->where(function ($query) use ($matchText) {
                $matchText($query, [
                    'tte_documents.document_number',
                    'activities.title',
                    'users.name',
                ]);
            })
            ->latest('tte_documents.id')
            ->limit(100)
            ->select(
                'tte_documents.id',
                'tte_documents.activity_id',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.tte_status',
                'tte_documents.review_status',
                'tte_documents.review_note',
                'tte_documents.paraf_at',
                'tte_documents.paraf_note',
                'activities.title as activity_title',
                'users.name as recipient_name',
            )
            ->get();

        $distributable = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.tte_status', 'signed')
            ->whereNull('tte_documents.distributed_at')
            ->when($filters['doc_type'] !== '', fn ($query) => $query->where('tte_documents.doc_type', $filters['doc_type']))
            ->where(function ($query) use ($matchText) {
                $matchText($query, [
                    'tte_documents.document_number',
                    'activities.title',
                    'users.name',
                ]);
            })
            ->latest('tte_documents.id')
            ->limit(100)
            ->select(
                'tte_documents.id',
                'tte_documents.activity_id',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.signed_at',
                'tte_documents.classification_code',
                'activities.title as activity_title',
                'users.name as recipient_name',
            )
            ->get();

        $signed = DB::table('tte_documents')
            ->join('activities', 'activities.id', '=', 'tte_documents.activity_id')
            ->leftJoin('users', 'users.id', '=', 'tte_documents.user_id')
            ->where('tte_documents.tte_status', 'signed')
            ->when($filters['doc_type'] !== '', fn ($query) => $query->where('tte_documents.doc_type', $filters['doc_type']))
            ->where(function ($query) use ($matchText) {
                $matchText($query, [
                    'tte_documents.document_number',
                    'tte_documents.sinde_number',
                    'activities.title',
                    'users.name',
                ]);
            })
            ->latest('tte_documents.id')
            ->limit(100)
            ->select(
                'tte_documents.id',
                'tte_documents.activity_id',
                'tte_documents.doc_type',
                'tte_documents.document_number',
                'tte_documents.sinde_number',
                'tte_documents.sinde_registered_at',
                'tte_documents.sinde_file_path',
                'tte_documents.distributed_at',
                'tte_documents.signed_at',
                'activities.title as activity_title',
                'users.name as recipient_name',
            )
            ->get()
            ->map(function ($row) {
                $row->has_sinde_file = $row->sinde_file_path !== null;
                unset($row->sinde_file_path);

                return $row;
            });

        return Inertia::render('Persuratan/Index', [
            'filters' => $filters,
            'docTypes' => $docTypes,
            'registers' => $registers,
            'pendingDocuments' => $pending,
            'distributableDocuments' => $distributable,
            'signedDocuments' => $signed,
            'canReview' => $request->user()?->hasRole('admin_bgtk') ?? false,
        ]);
    }
}
