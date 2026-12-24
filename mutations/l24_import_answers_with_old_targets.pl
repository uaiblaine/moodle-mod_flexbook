# L24_import_answers_with_old_targets: the editor gets the rows of an import as they were before their targets were changed.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~                $copied[$newid]->$field = $record->$field;
~;
    $to = q~~;
}
s/\Q$from\E/$to/;
