# FR_id_not_pinned: the save writes whichever row a content type's get_data() names.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        $fromform->id = $this->targetitem !== null ? (int) $this->targetitem->id : 0;~;
    $to = q~        // Mutated: the id is not pinned.~;
}
s/\Q$from\E/$to/;
