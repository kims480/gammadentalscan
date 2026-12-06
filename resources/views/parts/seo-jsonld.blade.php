{{-- Structured data for search engines and AI answer engines. Facts mirror the visible page copy. --}}
@php
$u = rtrim(url('/'), '/');
$graph = [
  ['@type'=>'Organization','@id'=>$u.'/#org','name'=>'Gamma Dental Radiology Center','alternateName'=>['Gamma Dental Scan','مركز جاما لأشعة الوجه والفكين'],'url'=>$u.'/','logo'=>url('/android-chrome-512x512.png'),'description'=>'Dental and maxillofacial radiology center serving dentists in Egypt and the Middle East.','areaServed'=>['Egypt','Middle East']],
  ['@type'=>'WebSite','@id'=>$u.'/#website','url'=>$u.'/','name'=>'Gamma Dental Scan','inLanguage'=>['en','ar'],'publisher'=>['@id'=>$u.'/#org']],
  ['@type'=>'MedicalBusiness','@id'=>$u.'/#business','name'=>'Gamma Dental Radiology Center','url'=>$u.'/','image'=>url('/android-chrome-512x512.png'),'medicalSpecialty'=>'Radiography','areaServed'=>['Egypt','Middle East'],'parentOrganization'=>['@id'=>$u.'/#org'],
    'hasOfferCatalog'=>['@type'=>'OfferCatalog','name'=>'Imaging services','itemListElement'=>[
      ['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>'Digital 2D imaging','description'=>'Digital panoramic, lateral and frontal cephalometric, cephalometric analysis, Water\'s view and hand-wrist radiographs.']],
      ['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>'3D CBCT imaging','description'=>'Cone-beam CT volumes for impacted teeth, endodontic and treatment assessment, lesions and orthodontics.']],
      ['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>'3D printing','description'=>'3D printed models and surgical guides produced from the patient\'s scan data.']],
      ['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>'Guided surgery and implant planning','description'=>'Support for dental implant planning and guided surgical procedures.']],
      ['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>'TMJ imaging','description'=>'Dedicated temporomandibular joint imaging to support diagnosis of jaw-joint disorders.']],
      ['@type'=>'Offer','itemOffered'=>['@type'=>'Service','name'=>'Clinical photography','description'=>'Standard intra-oral and extra-oral photographs for records and case planning.']],
    ]]],
  ['@type'=>'FAQPage','@id'=>$u.'/#faq','mainEntity'=>[
      ['@type'=>'Question','name'=>'Who can request a scan?','acceptedAnswer'=>['@type'=>'Answer','text'=>'Dentists and doctors with a registered account on our online portal.']],
      ['@type'=>'Question','name'=>'How do I submit a request?','acceptedAnswer'=>['@type'=>'Answer','text'=>'Log in to the portal, create a new request, enter the patient data and choose the purpose and the scans you need.']],
      ['@type'=>'Question','name'=>'Which scans are available?','acceptedAnswer'=>['@type'=>'Answer','text'=>'2D imaging (panoramic, cephalometric, Water\'s view, hand-wrist, TMJ), 3D CBCT, 3D printing and clinical photography.']],
      ['@type'=>'Question','name'=>'How do I receive the results?','acceptedAnswer'=>['@type'=>'Answer','text'=>'Results are delivered online through the portal as a cloud link, and as a soft copy or hard copy when requested.']],
      ['@type'=>'Question','name'=>'Can I follow the status of my request?','acceptedAnswer'=>['@type'=>'Answer','text'=>'Yes. Every request shows its current status in your dashboard until the results are ready.']],
  ]],
];
@endphp
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@graph'=>$graph], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) !!}</script>
