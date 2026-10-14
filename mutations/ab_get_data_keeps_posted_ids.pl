# AB_get_data_keeps_posted_ids: get_data() hands back the posted activity ids.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $from = q~        foreach ($this->authoritative_fields() as $field => $value) {
            $data->{$field} = $value;
        }
        if ($this->is_unusable_new_content($data->contentid ?? 0)) {~;
    $to = q~        if ($this->is_unusable_new_content($data->contentid ?? 0)) {~;
}
s/\Q$from\E/$to/;
