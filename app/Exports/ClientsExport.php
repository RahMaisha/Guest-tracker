<?php

namespace App\Exports;

use App\Models\Client;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithColumnWidths;

class ClientsExport implements FromCollection, WithHeadings, WithMapping, WithTitle, WithColumnWidths
{
    public function __construct(private string $filter = 'all') {}

    public function collection()
    {
        // Filters on when the guest visited, matching the on-screen list.
        // Previously keyed off intake_at, which excluded returning guests.
        $q = Client::with('createdBy')
            ->withCount('visits')
            ->withMax('visits', 'visit_date')
            // This is the guest report. Someone whose only visits are
            // interviews is a candidate and belongs to that channel, not in a
            // spreadsheet headed "Client / Company" with no hint of why they
            // came. Matches the dashboard's guest count.
            ->where(fn ($w) => $w
                ->whereHas('visits', fn ($v) => $v->guestTraffic())
                ->orWhereDoesntHave('visits'));

        if ($this->filter === 'today') {
            $q->visitedOn(today());
        } elseif ($this->filter === 'week') {
            // 'week' used to fall through and silently export everything.
            $q->visitedBetween(
                now()->startOfWeek(\Carbon\CarbonInterface::SATURDAY),
                now()->endOfWeek(\Carbon\CarbonInterface::FRIDAY)
            );
        } elseif ($this->filter === 'month') {
            $q->visitedInMonth(now()->month, now()->year);
        }

        return $q->orderByDesc('intake_at')->get();
    }

    public function headings(): array
    {
        return [
            '#', 'Client / Company', 'Contact Person', 'Phone', 'Age', 'Gender',
            'Client Type', 'Address', 'Referred By', 'First Visit',
            'Total Visits', 'Last Visit',
            'Visiting Person', 'Organization', 'Meeting Purpose',
            'Goal', 'Challenges', 'History',
            'Meeting Notes', 'Next Step', 'Follow-up Date', 'Next Meeting Agenda',
            'Recorded By',
        ];
    }

    public function map($row): array
    {
        static $i = 0; $i++;
        return [
            $i,
            $row->name,
            $row->contact,
            $row->phone,
            $row->age,
            $row->gender,
            $row->industry,
            $row->address,
            $row->referral,
            $row->intake_at?->format('d/m/Y h:i A'),
            // Total arrivals and the most recent one — the list shows these,
            // so the export should match rather than only the intake snapshot.
            $row->visits_count,
            $row->visits_max_visit_date
                ? \Carbon\Carbon::parse($row->visits_max_visit_date)->format('d/m/Y')
                : null,
            $row->visiting_person,
            $row->organization,
            $row->meeting_purpose,
            $row->goal,
            $row->challenges,
            $row->history,
            $row->meeting_notes,
            $row->next_step,
            $row->followup_date?->format('d/m/Y'),
            $row->next_meeting_agenda,
            $row->createdBy?->name,
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,  'B' => 25, 'C' => 20, 'D' => 15,
            'E' => 6,  'F' => 10, 'G' => 15, 'H' => 25,
            'I' => 18, 'J' => 18, 'K' => 12, 'L' => 14,
            'M' => 20, 'N' => 20, 'O' => 25, 'P' => 30,
            'Q' => 30, 'R' => 30, 'S' => 35, 'T' => 30,
            'U' => 15, 'V' => 35, 'W' => 18,
        ];
    }

    public function title(): string { return 'Clients'; }
}
