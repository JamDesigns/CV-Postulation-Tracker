<?php

use App\Enums\AttachmentCategory;
use App\Enums\AttachmentDirection;
use App\Models\Attachment;
use App\Models\JobApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
});

function attachmentTestJobApplication(): JobApplication
{
    return JobApplication::query()->create([
        'company_id' => companyId('Attachment Test Company'),
        'job_title' => 'Attachment Test Job',
    ]);
}

function createTransactionalTestAttachment(
    JobApplication $jobApplication,
    string $path,
): Attachment {
    Storage::disk('local')->put($path, 'attachment content');

    return Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => basename($path),
        'category' => AttachmentCategory::Application,
        'direction' => AttachmentDirection::Internal,
        'file_path' => $path,
        'original_name' => basename($path),
    ]);
}

test('it suggests a normalized name from the original filename', function (
    string $originalName,
    string $expectedName,
) {
    expect(Attachment::suggestNameFromOriginalFilename($originalName))
        ->toBe($expectedName);
})->with([
    'url encoded spaces' => [
        'prueba%20tecnica_backend.pdf',
        'Prueba Tecnica Backend',
    ],
    'repeated separators' => [
        'oferta---backend__senior.pdf',
        'Oferta Backend Senior',
    ],
    'brackets and parentheses' => [
        'documentacion(empresa)[final].docx',
        'Documentacion Empresa Final',
    ],
    'symbols' => [
        'entrevista+tecnica@empresa.pdf',
        'Entrevista Tecnica Empresa',
    ],
    'unicode accents' => [
        'documentación técnica.pdf',
        'Documentación Técnica',
    ],
]);

test('it requires another category when category is other', function () {
    $jobApplication = attachmentTestJobApplication();

    expect(fn () => Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => 'Other attachment',
        'category' => AttachmentCategory::Other,
        'category_other' => null,
        'direction' => AttachmentDirection::Internal,
        'file_path' => 'attachments/test.txt',
        'original_name' => 'test.txt',
        'mime_type' => 'text/plain',
        'size' => 4,
    ]))->toThrow(ValidationException::class);
});

test('it clears another category when category is not other', function () {
    $jobApplication = attachmentTestJobApplication();

    $attachment = Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => 'Other attachment',
        'category' => AttachmentCategory::Other,
        'category_other' => 'Documento adicional',
        'direction' => AttachmentDirection::Internal,
        'file_path' => 'attachments/test.txt',
        'original_name' => 'test.txt',
        'mime_type' => 'text/plain',
        'size' => 4,
    ]);

    $attachment->category = AttachmentCategory::Application;
    $attachment->save();

    expect($attachment->fresh()->category_other)->toBeNull();
});

test('it stores file metadata from the physical file', function () {
    $jobApplication = attachmentTestJobApplication();

    $path = 'attachments/job-applications/'
        .$jobApplication->id
        .'/metadata-test.txt';

    Storage::disk('local')->put($path, 'attachment content');

    $attachment = Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => 'Metadata Test',
        'category' => AttachmentCategory::Application,
        'direction' => AttachmentDirection::Internal,
        'file_path' => $path,
        'original_name' => 'metadata-test.txt',
    ]);

    expect($attachment->mime_type)
        ->toBe('text/plain')
        ->and($attachment->size)
        ->toBe(strlen('attachment content'));
});

test('it deletes the previous physical file when replacing it', function () {
    $jobApplication = attachmentTestJobApplication();

    $oldPath = 'attachments/job-applications/'
        .$jobApplication->id
        .'/old-file.txt';

    $newPath = 'attachments/job-applications/'
        .$jobApplication->id
        .'/new-file.txt';

    Storage::disk('local')->put($oldPath, 'old content');
    Storage::disk('local')->put($newPath, 'new attachment content');

    $attachment = Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => 'Old File',
        'category' => AttachmentCategory::Application,
        'direction' => AttachmentDirection::Internal,
        'file_path' => $oldPath,
        'original_name' => 'old-file.txt',
    ]);

    $attachment->forceFill([
        'file_path' => $newPath,
        'original_name' => 'new-file.txt',
    ])->save();

    $disk = Storage::disk('local');
    $freshAttachment = $attachment->fresh();

    expect($disk->exists($oldPath))
        ->toBeFalse()
        ->and($disk->exists($newPath))
        ->toBeTrue()
        ->and($freshAttachment->original_name)
        ->toBe('new-file.txt')
        ->and($freshAttachment->size)
        ->toBe(strlen('new attachment content'));
});

test('it deletes the physical file when the attachment is deleted', function () {
    $jobApplication = attachmentTestJobApplication();

    $path = 'attachments/job-applications/'
        .$jobApplication->id
        .'/deleted-file.txt';

    Storage::disk('local')->put($path, 'deleted content');

    $attachment = Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => 'Deleted File',
        'category' => AttachmentCategory::Application,
        'direction' => AttachmentDirection::Internal,
        'file_path' => $path,
        'original_name' => 'deleted-file.txt',
    ]);

    $attachmentId = $attachment->id;

    $attachment->delete();

    expect(Storage::disk('local')->exists($path))
        ->toBeFalse()
        ->and(
            Attachment::query()
                ->whereKey($attachmentId)
                ->exists(),
        )
        ->toBeFalse();
});

test('it deletes attachments and their physical files when the job application is deleted', function () {
    $jobApplication = attachmentTestJobApplication();

    $path = 'attachments/job-applications/'
        .$jobApplication->id
        .'/parent-delete-test.txt';

    Storage::disk('local')->put($path, 'parent delete content');

    $attachment = Attachment::query()->create([
        'job_application_id' => $jobApplication->id,
        'name' => 'Parent Delete Test',
        'category' => AttachmentCategory::Application,
        'direction' => AttachmentDirection::Internal,
        'file_path' => $path,
        'original_name' => 'parent-delete-test.txt',
    ]);

    $jobApplicationId = $jobApplication->id;
    $attachmentId = $attachment->id;

    JobApplication::destroy($jobApplicationId);

    expect(
        JobApplication::query()
            ->whereKey($jobApplicationId)
            ->exists(),
    )
        ->toBeFalse()
        ->and(
            Attachment::query()
                ->whereKey($attachmentId)
                ->exists(),
        )
        ->toBeFalse()
        ->and(Storage::disk('local')->exists($path))
        ->toBeFalse();
});

test('it restores the original attachment when file replacement is rolled back', function () {
    $jobApplication = attachmentTestJobApplication();

    $oldPath = 'attachments/rollback-original.txt';
    $newPath = 'attachments/rollback-replacement.txt';

    $attachment = createTransactionalTestAttachment(
        $jobApplication,
        $oldPath,
    );

    $originalAttributes = $attachment->refresh()->getAttributes();

    Storage::disk('local')->put($newPath, 'replacement content');

    expect(fn () => DB::transaction(function () use (
        $attachment,
        $oldPath,
        $newPath,
    ): void {
        $attachment->forceFill([
            'file_path' => $newPath,
            'original_name' => basename($newPath),
        ])->save();

        expect($attachment->fresh()->file_path)->toBe($newPath)
            ->and(Storage::disk('local')->exists($oldPath))
            ->toBeTrue();

        throw new RuntimeException(
            'Simulated attachment replacement failure.',
        );
    }))->toThrow(
        RuntimeException::class,
        'Simulated attachment replacement failure.',
    );

    expect($attachment->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and(Storage::disk('local')->exists($oldPath))
        ->toBeTrue()
        ->and(Storage::disk('local')->get($oldPath))
        ->toBe('attachment content');
});

test('it defers physical file removal until the outer transaction commits', function () {
    $jobApplication = attachmentTestJobApplication();

    $oldPath = 'attachments/deferred-original.txt';
    $newPath = 'attachments/deferred-replacement.txt';

    $attachment = createTransactionalTestAttachment(
        $jobApplication,
        $oldPath,
    );

    Storage::disk('local')->put($newPath, 'replacement content');

    DB::transaction(function () use (
        $attachment,
        $oldPath,
        $newPath,
    ): void {
        $attachment->forceFill([
            'file_path' => $newPath,
            'original_name' => basename($newPath),
        ])->save();

        expect(Storage::disk('local')->exists($oldPath))
            ->toBeTrue()
            ->and(Storage::disk('local')->exists($newPath))
            ->toBeTrue();
    });

    expect(Storage::disk('local')->exists($oldPath))
        ->toBeFalse()
        ->and(Storage::disk('local')->exists($newPath))
        ->toBeTrue()
        ->and($attachment->fresh()->file_path)
        ->toBe($newPath);
});

test('it restores the attachment and preserves its file when deletion is rolled back', function () {
    $jobApplication = attachmentTestJobApplication();

    $path = 'attachments/deletion-rollback.txt';

    $attachment = createTransactionalTestAttachment(
        $jobApplication,
        $path,
    );

    $originalAttributes = $attachment->refresh()->getAttributes();

    expect(fn () => DB::transaction(function () use (
        $attachment,
        $path,
    ): void {
        $attachment->delete();

        expect($attachment->fresh())->toBeNull()
            ->and(Storage::disk('local')->exists($path))
            ->toBeTrue();

        throw new RuntimeException(
            'Simulated attachment deletion failure.',
        );
    }))->toThrow(
        RuntimeException::class,
        'Simulated attachment deletion failure.',
    );

    $restoredAttachment = Attachment::query()->findOrFail(
        $attachment->getKey(),
    );

    expect($restoredAttachment->getAttributes())
        ->toBe($originalAttributes)
        ->and(Storage::disk('local')->exists($path))
        ->toBeTrue()
        ->and(Storage::disk('local')->get($path))
        ->toBe('attachment content');
});

test('it preserves the attachment and its file when deletion is cancelled', function () {
    $jobApplication = attachmentTestJobApplication();

    $path = 'attachments/cancelled-deletion.txt';

    $attachment = createTransactionalTestAttachment(
        $jobApplication,
        $path,
    );

    $originalAttributes = $attachment->refresh()->getAttributes();

    Attachment::deleting(
        function (Attachment $record) use ($attachment): ?bool {
            if ($record->getKey() === $attachment->getKey()) {
                return false;
            }

            return null;
        },
    );

    expect(fn () => $attachment->delete())->toThrow(
        RuntimeException::class,
        'Transactional model deletion was cancelled.',
    );

    expect($attachment->refresh()->getAttributes())
        ->toBe($originalAttributes)
        ->and(Storage::disk('local')->exists($path))
        ->toBeTrue();
});

test('it preserves a shared physical file until its last attachment is deleted', function () {
    $jobApplication = attachmentTestJobApplication();

    $path = 'attachments/shared-deletion.txt';

    $firstAttachment = createTransactionalTestAttachment(
        $jobApplication,
        $path,
    );

    $secondAttachment = createTransactionalTestAttachment(
        $jobApplication,
        $path,
    );

    $firstAttachment->delete();

    expect(
        Attachment::query()
            ->whereKey($firstAttachment->getKey())
            ->exists(),
    )->toBeFalse()
        ->and($secondAttachment->fresh()->file_path)
        ->toBe($path)
        ->and(Storage::disk('local')->exists($path))
        ->toBeTrue();

    $secondAttachment->delete();

    expect(
        Attachment::query()
            ->where('file_path', $path)
            ->exists(),
    )->toBeFalse()
        ->and(Storage::disk('local')->exists($path))
        ->toBeFalse();
});

test('it preserves a shared physical file when another attachment is replaced', function () {
    $jobApplication = attachmentTestJobApplication();

    $sharedPath = 'attachments/shared-replacement.txt';
    $newPath = 'attachments/replacement-file.txt';

    $firstAttachment = createTransactionalTestAttachment(
        $jobApplication,
        $sharedPath,
    );

    $secondAttachment = createTransactionalTestAttachment(
        $jobApplication,
        $sharedPath,
    );

    Storage::disk('local')->put($newPath, 'replacement content');

    $firstAttachment->forceFill([
        'file_path' => $newPath,
        'original_name' => basename($newPath),
    ])->save();

    expect($firstAttachment->fresh()->file_path)
        ->toBe($newPath)
        ->and($secondAttachment->fresh()->file_path)
        ->toBe($sharedPath)
        ->and(Storage::disk('local')->exists($sharedPath))
        ->toBeTrue()
        ->and(Storage::disk('local')->exists($newPath))
        ->toBeTrue();

    $secondAttachment->delete();

    expect(Storage::disk('local')->exists($sharedPath))
        ->toBeFalse()
        ->and(Storage::disk('local')->exists($newPath))
        ->toBeTrue();
});

test('it restores the application and all attachments when cascading deletion fails', function () {
    $jobApplication = attachmentTestJobApplication();

    $firstPath = 'attachments/cascade-first.txt';
    $secondPath = 'attachments/cascade-second.txt';

    $firstAttachment = createTransactionalTestAttachment(
        $jobApplication,
        $firstPath,
    );

    $secondAttachment = createTransactionalTestAttachment(
        $jobApplication,
        $secondPath,
    );

    $originalApplication = $jobApplication->refresh()->getAttributes();
    $originalFirstAttachment = $firstAttachment->refresh()->getAttributes();
    $originalSecondAttachment = $secondAttachment->refresh()->getAttributes();

    $deletedAttachments = 0;

    Attachment::deleted(
        function (Attachment $record) use (
            $jobApplication,
            &$deletedAttachments,
        ): void {
            if ($record->job_application_id !== $jobApplication->getKey()) {
                return;
            }

            $deletedAttachments++;

            if ($deletedAttachments === 2) {
                throw new RuntimeException(
                    'Simulated cascading attachment deletion failure.',
                );
            }
        },
    );

    expect(fn () => JobApplication::destroy($jobApplication->getKey()))->toThrow(
        RuntimeException::class,
        'Simulated cascading attachment deletion failure.',
    );

    expect($deletedAttachments)->toBe(2)
        ->and($jobApplication->refresh()->getAttributes())
        ->toBe($originalApplication)
        ->and($firstAttachment->refresh()->getAttributes())
        ->toBe($originalFirstAttachment)
        ->and($secondAttachment->refresh()->getAttributes())
        ->toBe($originalSecondAttachment)
        ->and($jobApplication->attachments()->count('*'))
        ->toBe(2)
        ->and(Storage::disk('local')->exists($firstPath))
        ->toBeTrue()
        ->and(Storage::disk('local')->exists($secondPath))
        ->toBeTrue();
});
