# FTC_form_opens_on_posted_ids: The posted advanced JSON names the files a form prepares.
# Two statements hold it, the reserved keys and the derived values written last; either alone is enough, so both go.
# Literal text on both sides: \Q quotes the pattern and the replacement is a variable.
BEGIN {
    $keys = q~if (!in_array((string) $key, self::RESERVED_ADVANCED_KEYS, true)) {~;
    $nokeys = q~if ((string) $key !== '') {~;
    $from = q~        foreach ($this->authoritative_fields() as $field => $value) {
            $data->{$field} = $value;
        }
        $data->id = $this->targetitem !== null ? (int) $this->targetitem->id : 0;
        // Prefilled~;
    $to = q~        // Prefilled~;
}
s/\Q$keys\E/$nokeys/ && s/\Q$from\E/$to/;
