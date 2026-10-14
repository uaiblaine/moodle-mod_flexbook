# EC_window_read_unbounded: The window read loses its plain range conjunct.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~WHERE timecreated >= :aftertlow AND timecreated <= :until
                    AND (timecreated > :aftert~;
    $to = q~WHERE timecreated <= :until AND :aftertlow >= 0
                    AND (timecreated > :aftert~;
}
s/\Q$from\E/$to/;
