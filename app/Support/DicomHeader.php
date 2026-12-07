<?php

namespace App\Support;

/**
 * Minimal DICOM Part 10 header reader: returns the handful of attributes the OHIF viewer needs
 * from the first bytes of a file (everything before the pixel data). Not a general DICOM library.
 */
class DicomHeader
{
    const IMPLICIT_LE = '1.2.840.10008.1.2';
    const DEFLATED = '1.2.840.10008.1.2.1.99';
    const BIG_ENDIAN = '1.2.840.10008.1.2.2';

    // tag (group<<16|element) => [name, type]  types: str, us, is, ds (backslash list of numbers), dsl (list), strl (list)
    const TAGS = [
        0x00080008 => ['ImageType', 'strl'],
        0x00080016 => ['SOPClassUID', 'str'],
        0x00080018 => ['SOPInstanceUID', 'str'],
        0x00080020 => ['StudyDate', 'str'],
        0x00080030 => ['StudyTime', 'str'],
        0x00080050 => ['AccessionNumber', 'str'],
        0x00080060 => ['Modality', 'str'],
        0x00081030 => ['StudyDescription', 'str'],
        0x0008103E => ['SeriesDescription', 'str'],
        0x00100010 => ['PatientName', 'str'],
        0x00100020 => ['PatientID', 'str'],
        0x00100040 => ['PatientSex', 'str'],
        0x00180050 => ['SliceThickness', 'ds'],
        0x0020000D => ['StudyInstanceUID', 'str'],
        0x0020000E => ['SeriesInstanceUID', 'str'],
        0x00200011 => ['SeriesNumber', 'is'],
        0x00200013 => ['InstanceNumber', 'is'],
        0x00200032 => ['ImagePositionPatient', 'dsl'],
        0x00200037 => ['ImageOrientationPatient', 'dsl'],
        0x00200052 => ['FrameOfReferenceUID', 'str'],
        0x00280002 => ['SamplesPerPixel', 'us'],
        0x00280004 => ['PhotometricInterpretation', 'str'],
        0x00280006 => ['PlanarConfiguration', 'us'],
        0x00280008 => ['NumberOfFrames', 'is'],
        0x00280010 => ['Rows', 'us'],
        0x00280011 => ['Columns', 'us'],
        0x00280030 => ['PixelSpacing', 'dsl'],
        0x00280100 => ['BitsAllocated', 'us'],
        0x00280101 => ['BitsStored', 'us'],
        0x00280102 => ['HighBit', 'us'],
        0x00280103 => ['PixelRepresentation', 'us'],
        0x00281050 => ['WindowCenter', 'dsl'],
        0x00281051 => ['WindowWidth', 'dsl'],
        0x00281052 => ['RescaleIntercept', 'ds'],
        0x00281053 => ['RescaleSlope', 'ds'],
    ];
    const LONG_VR = ['OB', 'OD', 'OF', 'OL', 'OV', 'OW', 'SQ', 'UC', 'UN', 'UR', 'UT'];

    /** @return array|null attributes by name (+ TransferSyntaxUID), or null when this is not a readable DICOM file */
    public static function parse(string $b): ?array
    {
        $n = strlen($b);
        if ($n < 140 || substr($b, 128, 4) !== 'DICM') return null;
        $pos = 132;
        $ts = '1.2.840.10008.1.2.1';
        // file meta group 0002 is always explicit VR little endian
        while ($pos + 8 <= $n) {
            $g = unpack('v', substr($b, $pos, 2))[1];
            if ($g !== 0x0002) break;
            $e = unpack('v', substr($b, $pos + 2, 2))[1];
            $vr = substr($b, $pos + 4, 2);
            if (in_array($vr, self::LONG_VR, true)) { $len = unpack('V', substr($b, $pos + 8, 4))[1]; $hdr = 12; }
            else { $len = unpack('v', substr($b, $pos + 6, 2))[1]; $hdr = 8; }
            if ($e === 0x0010) $ts = rtrim(substr($b, $pos + $hdr, $len), "\0 ");
            $pos += $hdr + $len;
        }
        if ($ts === self::DEFLATED || $ts === self::BIG_ENDIAN) return null;
        $implicit = $ts === self::IMPLICIT_LE;
        $out = ['TransferSyntaxUID' => $ts];

        while ($pos + 8 <= $n) {
            $g = unpack('v', substr($b, $pos, 2))[1];
            $e = unpack('v', substr($b, $pos + 2, 2))[1];
            $tag = ($g << 16) | $e;
            if ($tag === 0x7FE00010) break; // pixel data: header is complete
            if ($g === 0xFFFE) return $out;  // stray item/delimiter at top level
            if ($implicit) {
                $vr = null; $len = unpack('V', substr($b, $pos + 4, 4))[1]; $hdr = 8;
            } else {
                $vr = substr($b, $pos + 4, 2);
                if (in_array($vr, self::LONG_VR, true)) { $len = unpack('V', substr($b, $pos + 8, 4))[1]; $hdr = 12; }
                else { $len = unpack('v', substr($b, $pos + 6, 2))[1]; $hdr = 8; }
            }
            $isSeq = $vr === 'SQ' || ($implicit && $len === 0xFFFFFFFF);
            if ($isSeq || $len === 0xFFFFFFFF) {
                $pos += $hdr;
                if ($len !== 0xFFFFFFFF) { $pos += $len; continue; }
                if (!self::skipUndefined($b, $pos, $implicit)) return null; // header longer than what we read
                continue;
            }
            if ($pos + $hdr + $len > $n) return null; // value cut off: need more bytes
            if (isset(self::TAGS[$tag]) && $len <= 4096) {
                [$name, $type] = self::TAGS[$tag];
                $raw = substr($b, $pos + $hdr, $len);
                $out[$name] = self::decode($raw, $type);
            }
            $pos += $hdr + $len;
        }
        return isset($out['SOPInstanceUID'], $out['StudyInstanceUID'], $out['SeriesInstanceUID']) && $pos >= 0 ? $out : null;
    }

    private static function decode(string $raw, string $type)
    {
        if ($type === 'us') return strlen($raw) >= 2 ? unpack('v', $raw)[1] : null;
        $s = rtrim($raw, "\0 ");
        if ($type === 'str') return trim($s);
        if ($type === 'is') return $s === '' ? null : (int) trim($s);
        if ($type === 'ds') return $s === '' ? null : (float) trim($s);
        $parts = array_values(array_filter(array_map('trim', explode('\\', $s)), fn ($x) => $x !== ''));
        if ($type === 'dsl') return array_map('floatval', $parts);
        return $parts; // strl
    }

    /** Skips the items of an undefined-length sequence; $pos ends after the sequence delimiter. */
    private static function skipUndefined(string $b, int &$pos, bool $implicit): bool
    {
        $n = strlen($b);
        while ($pos + 8 <= $n) {
            $g = unpack('v', substr($b, $pos, 2))[1];
            $e = unpack('v', substr($b, $pos + 2, 2))[1];
            $len = unpack('V', substr($b, $pos + 4, 4))[1];
            if ($g === 0xFFFE && $e === 0xE0DD) { $pos += 8; return true; }  // sequence delimiter
            if ($g === 0xFFFE && $e === 0xE000) {                            // item
                $pos += 8;
                if ($len !== 0xFFFFFFFF) { $pos += $len; continue; }
                if (!self::skipItem($b, $pos, $implicit)) return false;
                continue;
            }
            return false;
        }
        return false;
    }

    private static function skipItem(string $b, int &$pos, bool $implicit): bool
    {
        $n = strlen($b);
        while ($pos + 8 <= $n) {
            $g = unpack('v', substr($b, $pos, 2))[1];
            $e = unpack('v', substr($b, $pos + 2, 2))[1];
            if ($g === 0xFFFE && $e === 0xE00D) { $pos += 8; return true; } // item delimiter
            if ($implicit) { $vr = null; $len = unpack('V', substr($b, $pos + 4, 4))[1]; $hdr = 8; }
            else {
                $vr = substr($b, $pos + 4, 2);
                if (in_array($vr, self::LONG_VR, true)) { $len = unpack('V', substr($b, $pos + 8, 4))[1]; $hdr = 12; }
                else { $len = unpack('v', substr($b, $pos + 6, 2))[1]; $hdr = 8; }
            }
            $pos += $hdr;
            if ($len === 0xFFFFFFFF) { if (!self::skipUndefined($b, $pos, $implicit)) return false; }
            else $pos += $len;
        }
        return false;
    }
}
