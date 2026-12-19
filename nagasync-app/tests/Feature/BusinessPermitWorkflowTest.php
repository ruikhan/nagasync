<?php

namespace Tests\Feature;

use App\Models\BusinessEndorsement;
use App\Models\DocumentRequest;
use App\Models\DocumentRequirement;
use App\Models\User;
use App\Notifications\DocumentStatusChanged;
use Database\Seeders\CityDocumentRequirementsSeeder;
use Database\Seeders\DocumentRequirementSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BusinessPermitWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([DocumentRequirementSeeder::class, CityDocumentRequirementsSeeder::class]);
    }

    public function test_submitting_business_permit_auto_creates_four_parallel_endorsements(): void
    {
        $barangay = $this->barangay('Triangulo');
        $owner = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);

        $this->actingAs($owner)
            ->post(route('documents.store'), $this->permitPayload($owner))
            ->assertSessionHasNoErrors();

        $permit = DocumentRequest::where('document_type', 'Business Permit (New)')->firstOrFail();

        $this->assertSame('bplo', $permit->office);
        $this->assertEqualsCanonicalizing(
            BusinessEndorsement::DEPARTMENTS,
            $permit->endorsements()->pluck('department')->all()
        );
        $this->assertTrue($permit->endorsements()->get()->every(fn ($e) => $e->status === 'pending'));
    }

    public function test_department_clerks_only_act_on_their_own_endorsement_and_cannot_manage_permit(): void
    {
        $barangay = $this->barangay('San Francisco');
        $owner = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $permit = $this->submitPermit($owner);

        $zoningClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'zoning']);
        $zoningEndorsement = $permit->endorsements()->where('department', 'zoning')->firstOrFail();
        $bfpEndorsement = $permit->endorsements()->where('department', 'bfp')->firstOrFail();

        // Zoning clerk sees the permit in the queue and review screen
        $this->actingAs($zoningClerk)
            ->get(route('staff.documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('documents.data', 1));

        $this->actingAs($zoningClerk)
            ->get(route('staff.documents.review', $permit))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('can_manage_request', false)
                ->has('endorsements', 4));

        // Zoning clerk can clear Zoning endorsement, but is forbidden from BFP endorsement
        $this->actingAs($zoningClerk)
            ->patch(route('staff.endorsements.update', $zoningEndorsement), ['status' => 'cleared'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cleared', $zoningEndorsement->fresh()->status);

        $this->actingAs($zoningClerk)
            ->patch(route('staff.endorsements.update', $bfpEndorsement), ['status' => 'cleared'])
            ->assertForbidden();

        // Zoning clerk cannot verify attachments, assess fees, approve permit, or release at counter
        $att = $permit->attachments()->whereNull('linked_document_request_id')->firstOrFail();
        $this->actingAs($zoningClerk)->post(route('staff.attachments.verify', $att))->assertForbidden();
        $this->actingAs($zoningClerk)->post(route('staff.documents.assess', $permit), ['declared_amount' => 100000])->assertForbidden();
        $this->actingAs($zoningClerk)->patch(route('staff.documents.update', $permit), ['status' => 'approved'])->assertForbidden();
    }

    public function test_flagging_endorsement_sends_permit_back_and_notifies_owner(): void
    {
        Notification::fake();
        $barangay = $this->barangay('Abella');
        $owner = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $permit = $this->submitPermit($owner);

        $bfpClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'bfp']);
        $bfpEndorsement = $permit->endorsements()->where('department', 'bfp')->firstOrFail();

        $this->actingAs($bfpClerk)
            ->patch(route('staff.endorsements.update', $bfpEndorsement), [
                'status'  => 'flagged',
                'remarks' => 'Fire extinguisher placement missing on floor plan.',
            ])
            ->assertSessionHasNoErrors();

        $fresh = $permit->fresh();
        $this->assertSame('needs_resubmission', $fresh->status);
        $this->assertStringContainsString('BFP:', (string) $fresh->remarks);
        Notification::assertSentTo($owner, DocumentStatusChanged::class);
    }

    public function test_permit_cannot_be_approved_until_all_endorsements_clear_and_pdf_downloads_when_released(): void
    {
        $barangay = $this->barangay('Dayangdang');
        $owner = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $permit = $this->submitPermit($owner);
        $bploClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'bplo']);

        // Verify all uploaded attachments and assess fee
        $permit->attachments()->whereNull('linked_document_request_id')->update(['review_status' => 'verified']);
        $this->actingAs($bploClerk)
            ->post(route('staff.documents.assess', $permit), [
                'declared_amount'        => 200000,
                'barangay_clearance_fee' => 250,
            ])
            ->assertSessionHasNoErrors();

        // Still blocked because departmental endorsements are pending
        try {
            $permit->fresh()->update(['status' => 'approved']);
            $this->fail('Expected ValidationException when endorsements are incomplete.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Clear all 4 departments in parallel
        foreach (BusinessEndorsement::DEPARTMENTS as $dept) {
            $clerk = $this->userWithRole('city_staff', $barangay, ['office' => $dept]);
            $endorsement = $permit->endorsements()->where('department', $dept)->firstOrFail();

            $this->actingAs($clerk)
                ->patch(route('staff.endorsements.update', $endorsement), ['status' => 'cleared'])
                ->assertSessionHasNoErrors();
        }

        // Now BPLO approves
        $this->actingAs($bploClerk)
            ->patch(route('staff.documents.update', $permit), ['status' => 'approved'])
            ->assertSessionHasNoErrors();

        $this->assertSame('approved', $permit->fresh()->status);

        // Release at Counter
        $this->actingAs($bploClerk)
            ->post(route('staff.release', $permit), [
                'official_receipt_no' => 'OR-2026-8891',
                'amount_paid'         => $permit->fresh()->fee_total,
                'id_checked'          => true,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('released', $permit->fresh()->status);

        // Citizen owners are blocked from direct PDF downloads to prevent tampering; City Hall staff can print
        $this->actingAs($owner)->get(route('documents.pdf', $permit))->assertForbidden();

        $pdfResponse = $this->actingAs($bploClerk)->get(route('documents.pdf', $permit));
        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
    }

    public function test_non_permit_city_documents_do_not_create_endorsements_or_pdf(): void
    {
        $barangay = $this->barangay('Sabang');
        $owner = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $cityStaff = $this->userWithRole('city_staff', $barangay);
        $doc = DocumentRequest::create([
            'user_id'         => $owner->id,
            'barangay_id'     => $barangay->id,
            'document_type'   => 'Community Tax Certificate',
            'purpose'         => 'Employment',
            'tracking_number' => DocumentRequest::generateTrackingNumber(),
            'status'          => 'released',
            'released_at'     => now(),
        ]);

        $this->assertSame(0, $doc->endorsements()->count());
        $this->actingAs($owner)->get(route('documents.pdf', $doc))->assertForbidden();
        $this->actingAs($cityStaff)->get(route('documents.pdf', $doc))->assertNotFound();
    }

    public function test_non_bplo_general_city_clerk_cannot_access_or_process_business_permits(): void
    {
        $barangay = $this->barangay('Concepcion Grande');
        $owner = $this->userWithRole('citizen', $barangay, ['resident_verified_at' => now()]);
        $permit = $this->submitPermit($owner);

        $generalClerk = $this->userWithRole('city_staff', $barangay, ['office' => null]);
        $mayorClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'mayor']);
        $bploClerk = $this->userWithRole('city_staff', $barangay, ['office' => 'bplo']);
        $zoningEndorsement = $permit->endorsements()->where('department', 'zoning')->firstOrFail();

        // General City Hall clerk (office = null) and non-BPLO office clerks do not see the permit in their queue
        $this->actingAs($generalClerk)
            ->get(route('staff.documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('documents.data', 0));

        $this->actingAs($mayorClerk)
            ->get(route('staff.documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('documents.data', 0));

        // BPLO clerk sees the Business Permit in their queue and can manage it
        $this->actingAs($bploClerk)
            ->get(route('staff.documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('documents.data', 1));

        foreach ([$generalClerk, $mayorClerk] as $unauthorized) {
            $this->actingAs($unauthorized)->get(route('staff.documents.review', $permit))->assertForbidden();
            $this->actingAs($unauthorized)->post(route('staff.documents.assess', $permit), ['declared_amount' => 100000])->assertForbidden();
            $this->actingAs($unauthorized)->patch(route('staff.documents.update', $permit), ['status' => 'approved'])->assertForbidden();
            $this->actingAs($unauthorized)->patch(route('staff.endorsements.update', $zoningEndorsement), ['status' => 'cleared'])->assertForbidden();
        }
    }

    private function submitPermit(User $owner): DocumentRequest
    {
        $this->actingAs($owner)
            ->post(route('documents.store'), $this->permitPayload($owner))
            ->assertSessionHasNoErrors();

        return DocumentRequest::where('document_type', 'Business Permit (New)')->latest('id')->firstOrFail();
    }

    private function permitPayload(User $owner): array
    {
        $files = [];
        $links = [];

        foreach (DocumentRequirement::where('document_type', 'Business Permit (New)')->required()->get() as $req) {
            if ($req->isIssuedKind()) {
                $issued = DocumentRequest::create([
                    'user_id'         => $owner->id,
                    'barangay_id'     => $owner->barangay_id,
                    'document_type'   => $req->satisfied_by_type,
                    'purpose'         => 'Business',
                    'tracking_number' => DocumentRequest::generateTrackingNumber(),
                    'status'          => 'released',
                    'issued_at'       => now(),
                    'released_at'     => now(),
                ]);
                $links[$req->id] = $issued->id;
            } else {
                $files[$req->id] = UploadedFile::fake()->image("req-{$req->id}.jpg");
            }
        }

        return [
            'document_type' => 'Business Permit (New)',
            'personal_info' => [
                'business_name'    => 'Bikol Roastery Cafe',
                'business_address' => '15 Magsaysay Ave',
                'business_nature'  => 'Food and Beverage',
                'dti_sec_no'       => 'DTI-2026-00421',
                'declared_capital' => 200000,
            ],
            'files' => $files,
            'links' => $links,
        ];
    }
}
