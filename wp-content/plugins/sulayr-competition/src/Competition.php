<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * A competition of the calendar, as read from its post.
 */
class Competition {

    public int $id = 0;
    public string $name = '';
    /** Post status: only the published ones are in the calendar. */
    public string $post_status = '';
    public string $date = '';
    public string $location = '';
    public string $modality = '';
    public string $distance = '';
    public string $deadline = '';
    public string $url = '';
    public bool $cancelled = false;
    public int $ranking_id = 0;
    /** @var array<string, string> Slug => name. */
    public array $categories = [];

    public function season(): int {
        return (int) substr( $this->date, 0, 4 );
    }

    public function is_published(): bool {
        return 'publish' === $this->post_status && '' !== $this->date;
    }

    /**
     * Fields that CsvDiff compares.
     */
    public function to_csv_fields(): array {
        return [
            'name' => $this->name,
            'date' => $this->date,
            'location' => $this->location,
            'categories' => array_values( $this->categories ),
            'modality' => $this->modality,
            'distance' => $this->distance,
            'deadline' => $this->deadline,
            'url' => $this->url,
        ];
    }
}
