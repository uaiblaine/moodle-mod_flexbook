# F_defaults_check_trips_on_duplicates: The defaults existence check is a get_record again, which warns on the rows lag already doubled.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                        $rows = $DB->get_records(
                            'flexbook_defaults',
                            ['type' => $record->type, 'courseid' => $record->courseid],
                            'id ASC',
                            'id',
                            0,
                            1
                        );
                        return $rows ? reset($rows) : false;~;
    $to = q~                        return $DB->get_record(
                            'flexbook_defaults',
                            ['type' => $record->type, 'courseid' => $record->courseid],
                            'id'
                        );~;
}
s/\Q$from\E/$to/;
