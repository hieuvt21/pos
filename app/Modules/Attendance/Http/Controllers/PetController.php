<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Services\PetGame;
use App\Modules\Attendance\Support\PetCatalog;
use App\Modules\Attendance\Support\PetSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Game nuôi thú chấm công: Vườn thú, chọn thú tháng này, chọn cây may mắn, cài đặt game. */
class PetController extends Controller
{
    public function __construct(private readonly PetGame $game) {}

    public function garden(Request $request): Response
    {
        $admin = $request->user()->can('attendance.settings');
        $try = $request->boolean('sinhnhat') && $admin; // xem thử bóng bay sinh nhật
        $tryTrees = $request->boolean('cay') && $admin; // xem thử cây may mắn trong vườn (cây mẫu của mọi người)

        return Inertia::render('Attendance/Garden', $this->game->garden($request->user(), $try, $tryTrees) + [
            'canSettings' => $request->user()->can('attendance.settings'),
            'now' => now()->toIso8601String(), // cảnh Vườn thú: ngày / đêm theo giờ máy chủ
        ]);
    }

    public function pickTree(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['tree' => ['required', Rule::in(array_keys(PetCatalog::TREES))]],
            ['tree.*' => 'Vui lòng chọn cây.'],
        );
        $this->game->pickTree($request->user(), $data['tree']);

        return back()->with('success', 'Đã chọn cây '.mb_strtolower(PetCatalog::treeName($data['tree'])).' cho năm '.now()->year.'.');
    }

    /** Nhân viên tự chọn thú của tháng này (mỗi tháng một lần, quyết định #104). */
    public function pickSpecies(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['species' => ['required', Rule::in(array_keys(PetCatalog::SPECIES))]],
            ['species.*' => 'Vui lòng chọn thú.'],
        );
        $this->game->pickSpecies($request->user(), $data['species']);

        return back()->with('success', 'Đã chọn '.mb_strtolower(PetCatalog::speciesName($data['species'])).' '.PetCatalog::petName($data['species']).' cho tháng '.now()->month.'.');
    }

    public function settings(): Response
    {
        return Inertia::render('Attendance/PetSettings', $this->game->settingsPage());
    }

    public function update(Request $request): RedirectResponse
    {
        $species = array_keys(PetCatalog::SPECIES);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'pick' => ['required', Rule::in(PetSettings::PICKS)],
            'schedule' => ['array'],
            'schedule.*' => ['nullable', Rule::in($species)],
            'excluded' => ['array'],
            'excluded.*' => [Rule::in($species)],
            'level' => ['required', Rule::in(array_keys(PetCatalog::LEVELS))],
            'free_absences' => ['required', 'integer', 'min:0', 'max:6'],
            'garden_public' => ['required', 'boolean'],
            'tree' => ['required', 'boolean'],
            'tree_mode' => ['required', Rule::in([PetSettings::OWN, PetSettings::SHARED])],
        ], [
            'free_absences.*' => 'Số ngày miễn từ 0 đến 6.',
            '*.in' => 'Giá trị không hợp lệ.',
        ]);

        $excluded = array_values(array_unique($data['excluded'] ?? []));
        if (count($species) - count($excluded) < 2) {
            throw ValidationException::withMessages(['excluded' => 'Cần giữ ít nhất 2 loài thú.']);
        }

        // Lịch: chỉ nhận các tháng sau tháng này (tháng đang nuôi và đã qua thì đã chốt)
        $current = now()->format('Y-m');
        $schedule = array_filter(PetSettings::get()['schedule'], fn ($ym) => $ym <= $current, ARRAY_FILTER_USE_KEY);
        foreach ($data['schedule'] ?? [] as $ym => $sp) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $ym) && $ym > $current && $sp) {
                $schedule[(string) $ym] = $sp;
            }
        }
        ksort($schedule);

        PetSettings::save([
            'enabled' => (bool) $data['enabled'],
            'pick' => $data['pick'],
            'schedule' => $schedule,
            'excluded' => $excluded,
            'level' => $data['level'],
            'free_absences' => (int) $data['free_absences'],
            'garden_public' => (bool) $data['garden_public'],
            'tree' => (bool) $data['tree'],
            'tree_mode' => $data['tree_mode'],
        ]);

        return redirect()->route('attendance.settings.pet')->with('success', 'Đã lưu cài đặt game nuôi thú.');
    }
}
