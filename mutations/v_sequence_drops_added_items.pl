# V_sequence_drops_added_items: A reorder drops an interaction added after the editor loaded.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            foreach (array_keys($records) as $id) {
                $ordered[(int) $id] = (int) $id;
            }
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
