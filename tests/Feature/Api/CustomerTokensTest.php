<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Files\Models\File;
use App\Modules\Files\Models\Folder;
use App\Modules\Files\Uploads\UploadSession;
use App\Modules\Identity\Permissions\Permission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * The fork's customer upload tokens (docs/diagnostics/diagnostics-integration.md):
 * an issuer mints an `upload_only` token bound to one folder, and whoever
 * holds it can push files into that folder and do nothing else. These pin
 * the properties that matter across upstream merges, in particular the
 * token-capped permission checks upstream added in 2.8.0.
 */

beforeEach(function () {
    Storage::fake('files');

    $this->issuer = staffWithPermissions([
        Permission::CreateApiTokens->value,
        Permission::Upload->value,
        Permission::UploadOnly->value,
    ]);
    $this->bound = makeFolder('Diagnostics');
    $this->other = makeFolder('Elsewhere');

    $this->issuerToken = $this->issuer->createToken('issuer', [
        Permission::CreateApiTokens->value,
        Permission::UploadOnly->value,
    ])->plainTextToken;
});

function customerToken(User $issuer, Folder $folder): string
{
    $token = $issuer->createToken('customer', [Permission::UploadOnly->value]);
    $token->accessToken->forceFill(['folder_id' => $folder->id])->save();

    return $token->plainTextToken;
}

test('an issuer token mints a folder-bound upload-only token', function () {
    $response = $this->withToken($this->issuerToken)->postJson('/api/v1/tokens', [
        'name' => 'Site A diagnostics',
        'abilities' => [Permission::UploadOnly->value],
        'folder_id' => $this->bound->id,
        'expires_in_days' => 7,
    ])->assertCreated()
        ->assertJsonPath('data.folder_id', $this->bound->id)
        ->assertJsonPath('data.abilities', [Permission::UploadOnly->value]);

    $minted = PersonalAccessToken::query()->findOrFail($response->json('data.id'));

    expect($minted->folder_id)->toBe($this->bound->id)
        ->and($response->json('data.plain_text'))->toBeString();
});

test('a minted token can never carry create_api_tokens', function () {
    $this->withToken($this->issuerToken)->postJson('/api/v1/tokens', [
        'name' => 'chain',
        'abilities' => [Permission::CreateApiTokens->value],
        'expires_in_days' => 7,
    ])->assertStatus(422);

    expect(PersonalAccessToken::query()->count())->toBe(1);
});

test('a token without create_api_tokens cannot mint', function () {
    $this->withToken(customerToken($this->issuer, $this->bound))->postJson('/api/v1/tokens', [
        'name' => 'nope',
        'abilities' => [Permission::UploadOnly->value],
        'expires_in_days' => 7,
    ])->assertForbidden();
});

test('a bound token uploads into its folder whatever folder_id it sends', function () {
    $this->withToken(customerToken($this->issuer, $this->bound))->post('/api/v1/files', [
        'file' => UploadedFile::fake()->create('diag.tar.gz', 4, 'application/gzip'),
        'folder_id' => $this->other->id,
    ], ['Accept' => 'application/json'])->assertCreated();

    expect(File::query()->sole()->folder_id)->toBe($this->bound->id);
});

test('a bound token whose folder is gone fails closed', function () {
    $token = customerToken($this->issuer, $this->bound);
    $this->bound->delete();

    $this->withToken($token)->post('/api/v1/files', [
        'file' => UploadedFile::fake()->create('diag.tar.gz', 4, 'application/gzip'),
    ], ['Accept' => 'application/json'])->assertForbidden();

    expect(File::query()->count())->toBe(0);
});

test('an upload-only token cannot read the library', function () {
    $token = customerToken($this->issuer, $this->bound);

    $this->withToken($token)->getJson('/api/v1/files')->assertForbidden();
    $this->withToken($token)->getJson('/api/v1/folders')->assertForbidden();
});

test('a bound token starts a chunked upload in its folder whatever folder_id it sends', function () {
    $this->withToken(customerToken($this->issuer, $this->bound))->postJson('/api/v1/uploads', [
        'filename' => 'diag.tar.gz',
        'size' => 2048,
        'folder_id' => $this->other->id,
    ])->assertOk();

    expect(UploadSession::query()->sole()->folder_id)->toBe($this->bound->id);
});

test('a bound token cannot use the chunked flow to make folders or new versions', function () {
    $token = customerToken($this->issuer, $this->bound);

    $this->withToken($token)->postJson('/api/v1/uploads', [
        'filename' => 'diag.tar.gz',
        'size' => 2048,
        'relative_path' => 'made/up/diag.tar.gz',
    ])->assertStatus(422);

    $this->withToken($token)->postJson('/api/v1/uploads', [
        'filename' => 'diag.tar.gz',
        'size' => 2048,
        'previous_file_id' => 1,
    ])->assertStatus(422);

    expect(UploadSession::query()->count())->toBe(0);
});

test('the customer tokens screen mints an upload-only token bound to the chosen folder', function () {
    confirmPassword($this->issuer);

    $this->actingAs($this->issuer)->post('/settings/customer-tokens', [
        'name' => 'Site B',
        'folder_id' => $this->bound->id,
        'expires_in_days' => 7,
    ])->assertRedirect(route('customer-tokens.index'));

    $minted = PersonalAccessToken::query()->where('name', 'Site B')->sole();

    expect($minted->abilities)->toBe([Permission::UploadOnly->value])
        ->and($minted->folder_id)->toBe($this->bound->id);
});

test('the customer tokens screen is closed to staff without create_api_tokens', function () {
    $staff = staffWithPermissions([Permission::Upload->value]);

    $this->actingAs($staff)->get('/settings/customer-tokens')->assertForbidden();
});

test('an issuer token can only hand out abilities it carries itself', function () {
    // Upstream 2.8.0 caps every permission check in an API request at the
    // calling token's abilities, so an issuer token holding create_api_tokens
    // alone may no longer mint upload_only tokens. Issuer tokens need both.
    $bare = $this->issuer->createToken('bare issuer', [Permission::CreateApiTokens->value])->plainTextToken;

    $this->withToken($bare)->postJson('/api/v1/tokens', [
        'name' => 'Site C',
        'abilities' => [Permission::UploadOnly->value],
        'folder_id' => $this->bound->id,
        'expires_in_days' => 7,
    ])->assertStatus(422);
});
