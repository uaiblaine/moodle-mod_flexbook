# SKG_row_picture_markup: The row carries core's picture markup, the name unescaped in it.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~            $pictures->add_to($record, $record->fullname);
~;
    $to = q~            $pictures->add_to($record, $record->fullname);
            $record->pictureonly = $record->fullname;
~;
}
s/\Q$from\E/$to/;
