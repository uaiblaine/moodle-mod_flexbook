# FR_type_not_pinned: the save writes whichever type a content type's get_data() sets.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $fromform->type = $this->authoritative_type();~;
    $to = q~        // Mutated: the type is not pinned.~;
}
s/\Q$from\E/$to/;
