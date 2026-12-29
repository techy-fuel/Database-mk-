<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsPeople;
use App\Models\AuditLog;
use App\Models\Person;
use GdImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photos live on the private disk and are served only to users who may see the person. */
class PhotoController extends Controller
{
    use FindsPeople;

    private const MAX_SIDE = 600;

    public function show(Request $request, int $person): StreamedResponse
    {
        $path = $this->person($request, $person)->photo_path;
        abort_unless($path && Storage::exists($path), 404);

        return Storage::response($path, null, ['Content-Type' => 'image/jpeg']);
    }

    public function store(Request $request, int $person): RedirectResponse
    {
        $person = $this->person($request, $person, true);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=50,min_height=50,max_width=6000,max_height=6000']]);

        $image = @imagecreatefromstring($request->file('photo')->get());
        if (! $image) {
            throw ValidationException::withMessages(['photo' => __('messages.bad_photo')]);
        }
        $path = 'photos/'.Str::uuid().'.jpg';
        Storage::put($path, $this->clean($image));
        $this->replace($person, $path, 'person.photo_changed');

        return back()->with('success', 'saved');
    }

    public function destroy(Request $request, int $person): RedirectResponse
    {
        $this->replace($this->person($request, $person, true), null, 'person.photo_removed');

        return back()->with('success', 'saved');
    }

    private function replace(Person $person, ?string $path, string $action): void
    {
        $old = $person->photo_path;
        $person->update(['photo_path' => $path]);
        AuditLog::record($action, $person);
        if ($old) {
            Storage::delete($old);
        }
    }

    /** Redrawing the picture drops hidden data, such as the location a phone adds. */
    private function clean(GdImage $source): string
    {
        [$w, $h] = [imagesx($source), imagesy($source)];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
        $target = imagecreatetruecolor($nw, $nh);
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($target, null, 85);

        return ob_get_clean();
    }
}
