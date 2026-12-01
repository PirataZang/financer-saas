<?php

namespace App\Http\Controllers;

use App\Attributes\Permission;
use App\Service\DocumentService;
use App\Service\FileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function __construct(
        protected DocumentService $documentService,
        protected FileService $files,
    ) {
    }

    #[Permission('documents.view')]
    public function list(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $perPage = min((int) $request->input('per_page', 15), 200);

        return response()->json($this->documentService->list($filters, $perPage));
    }

    /**
     * The {{variables}} the editor offers, as key + label.
     */
    #[Permission('documents.view')]
    public function variables(): JsonResponse
    {
        return response()->json(collect(DocumentService::VARIABLES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values());
    }

    /** With `files`: uuid => signed query for each image of the content (DocumentEditor builds the <img> links). */
    #[Permission('documents.view')]
    public function index(int $id): JsonResponse
    {
        $document = $this->documentService->index($id);

        return response()->json([...$document->toArray(), 'files' => $this->files->links($document->content ?? '')]);
    }

    /**
     * Image for the editor (toolbar button or paste), stored for the current company. Whoever can create or
     * edit a document can add images to it, hence the explicit check instead of a single #[Permission].
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermission('documents.create') || $user->hasPermission('documents.update'), 403, 'Você não possui permissão para realizar esta ação.');

        $request->validate(['image' => FileService::IMAGE_RULES], [
            'image.mimes' => 'Envie uma imagem PNG, JPG, GIF ou WebP.',
            'image.max' => 'A imagem passa de 5 MB.',
        ]);
        $file = $this->files->store($request->file('image'), 'documents', $user);

        return response()->json(['uuid' => $file->uuid, 'query' => $this->files->signedQuery($file)], 201);
    }

    #[Permission('documents.create')]
    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate($this->documentService->rules());

        return response()->json($this->documentService->create($validated), 201);
    }

    #[Permission('documents.update')]
    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate($this->documentService->rules(partial: true));

        return response()->json($this->documentService->update($id, $validated));
    }

    #[Permission('documents.delete')]
    public function delete(int $id): JsonResponse
    {
        $this->documentService->delete($id);

        return response()->json(['message' => 'Documento excluído com sucesso.']);
    }

    /**
     * The document as a PDF download, variables filled from the customer / project / value given.
     */
    #[Permission('documents.emit')]
    public function emit(Request $request, int $id)
    {
        $validated = $request->validate($this->documentService->emitRules());
        ['pdf' => $pdf, 'filename' => $filename] = $this->documentService->emit($id, $validated);

        return $pdf->download($filename);
    }
}
