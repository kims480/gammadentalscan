<?php

namespace Tests\Unit;

use App\Support\DoctorSearch;
use PHPUnit\Framework\TestCase;

class DoctorSearchTest extends TestCase
{
    private function rows()
    {
        return [
            ['name' => 'Mona Said', 'name_ar' => 'منى سعيد', 'phone' => '01011112222', 'keywords' => 'ortho braces', 'address' => 'Nasr City', 'notes' => '', 'created_at' => '2020-01-01', 'requests_count' => 2],
            ['name' => 'Ahmed Ali', 'name_ar' => 'أحمد علي', 'phone' => '01233334444', 'keywords' => 'implants', 'address' => 'Maadi', 'notes' => 'prefers whatsapp', 'created_at' => '2021-01-01', 'requests_count' => 9],
            ['name' => 'Ali Hassan', 'name_ar' => 'علي حسن', 'phone' => '', 'keywords' => '', 'address' => '', 'notes' => '', 'created_at' => null, 'requests_count' => 0],
        ];
    }

    private function names($rows)
    {
        return implode(',', array_column($rows, 'name'));
    }

    public function testPhoneFormatsAreComparable()
    {
        $this->assertSame(DoctorSearch::phoneKey('+20 10 1234 5678'), DoctorSearch::phoneKey('010-1234-5678'));
        $this->assertSame(DoctorSearch::phoneKey('0020 10 1234 5678'), DoctorSearch::phoneKey('01012345678'));
        $this->assertSame('', DoctorSearch::phoneKey('123'));
    }

    public function testArabicIsNormalised()
    {
        $this->assertSame(DoctorSearch::text('أَحْمَد'), DoctorSearch::text('احمد'));
        $this->assertSame(DoctorSearch::text('مصطفى'), DoctorSearch::text('مصطفي'));
        $this->assertSame('01012345678', DoctorSearch::phoneDigits('٠١٠١٢٣٤٥٦٧٨'));
    }

    public function testSearchByNameArabicNameAndPhone()
    {
        $this->assertSame('Mona Said', $this->names(DoctorSearch::run($this->rows(), 'mona')));
        $this->assertSame('Ahmed Ali', $this->names(DoctorSearch::run($this->rows(), 'احمد')));
        $this->assertSame('Ahmed Ali', $this->names(DoctorSearch::run($this->rows(), '3334444')));
        // a phone typed with spaces, a country code and Arabic digits is one term, not four keywords
        $this->assertSame('Mona Said', $this->names(DoctorSearch::run($this->rows(), '+٢٠ ١٠ ١١١١ ٢٢٢٢')));
    }

    public function testKeywordsAreAnded()
    {
        $this->assertSame('Ahmed Ali', $this->names(DoctorSearch::run($this->rows(), 'implants')));
        $this->assertSame('Mona Said', $this->names(DoctorSearch::run($this->rows(), 'ortho, nasr')));
        $this->assertSame('', $this->names(DoctorSearch::run($this->rows(), 'ortho maadi')));
    }

    public function testBestMatchComesFirst()
    {
        // "Ali Hassan" starts with the term; "Ahmed Ali" only contains it
        $this->assertSame('Ali Hassan,Ahmed Ali', $this->names(DoctorSearch::run($this->rows(), 'ali')));
    }

    public function testSortingKeepsEmptyValuesLast()
    {
        $this->assertSame('Ahmed Ali,Mona Said,Ali Hassan', $this->names(DoctorSearch::run($this->rows(), '', 'requests_count', 'desc')));
        $this->assertSame('Mona Said,Ahmed Ali,Ali Hassan', $this->names(DoctorSearch::run($this->rows(), '', 'created_at', 'asc')));
        $this->assertSame('Ahmed Ali,Mona Said,Ali Hassan', $this->names(DoctorSearch::run($this->rows(), '', 'created_at', 'desc')));
    }
}
