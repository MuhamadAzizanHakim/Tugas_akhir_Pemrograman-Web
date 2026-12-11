<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$username=trim((string)(getenv('DEMO_ADMIN_USERNAME')?:'camp-admin'));
$email=trim((string)(getenv('DEMO_ADMIN_EMAIL')?:'camp-admin@example.test'));
$password=(string)(getenv('DEMO_ADMIN_PASSWORD')?:'');
if(strlen($password)<12){fwrite(STDERR,"Atur DEMO_ADMIN_PASSWORD minimal 12 karakter sebelum menjalankan seed.\n");exit(1);}
$pdo=db();
$pdo->beginTransaction();
try{
  $q=$pdo->prepare('SELECT id_admin FROM akun_admin_mitra WHERE username=?');$q->execute([$username]);$tenantId=(int)$q->fetchColumn();
  if(!$tenantId){
    $stmt=$pdo->prepare('INSERT INTO akun_admin_mitra (kode_admin,nama_lengkap,nama_camp,lokasi_camp,alamat_basecamp,username,email,password_hash,no_whatsapp,kuota_maks_tenda,tanggal_dibuat,tanggal_kedaluwarsa) VALUES (?,?,?,?,?,?,?,?,?,20,CURRENT_DATE,DATE_ADD(CURRENT_DATE, INTERVAL 365 DAY))');
    $stmt->execute(['DEMO-'.strtoupper(bin2hex(random_bytes(3))),'Admin Demo','TeduhAlam Camp','Alahan Panjang','Basecamp Alahan Panjang',$username,$email,password_hash($password,PASSWORD_DEFAULT),'081266008899']);$tenantId=(int)$pdo->lastInsertId();
  }
  $exists=$pdo->prepare('SELECT COUNT(*) FROM tenda WHERE id_admin=?');$exists->execute([$tenantId]);
  if((int)$exists->fetchColumn()===0){
    $tents=[
      ['TND-001','Tenda Dome Borneo 4P Double Layer','Dome Double Layer','4 Orang',65000,6,'Tenda double layer dengan teras depan dan perlengkapan dasar.','https://images.unsplash.com/photo-1523987355523-c7b5b0dd90a7?auto=format&fit=crop&w=1000&q=80',['Double Layer Waterproof','Pasak & Tali Guyline','Footprint Alas']],
      ['TND-002','Tenda Guardian 2P Ultralight Pro','Ultralight','2 Orang',45000,5,'Tenda ringan untuk perjalanan berdua.','https://images.unsplash.com/photo-1478131143081-80f7f84ca84d?auto=format&fit=crop&w=1000&q=80',['Frame Alloy','Waterproof 3000mm','Ventilasi Anti-Embun']],
      ['TND-003','Tenda Keluarga Arpenaz 6.3 XL','Family Camp','6-8 Orang',135000,2,'Tenda keluarga dengan ruang tamu dan dua ruang tidur.','https://images.unsplash.com/photo-1537905569824-f89f14cceb68?auto=format&fit=crop&w=1000&q=80',['2 Kamar','Ruang Tamu','Double Layer']],
    ];
    foreach($tents as [$code,$name,$category,$capacity,$price,$stock,$description,$image,$tags]){
      $stmt=$pdo->prepare('INSERT INTO tenda (id_admin,kode_tenda,nama_tenda,kategori,kapasitas,harga_per_malam,gambar_utama_url,stok_total,deskripsi) VALUES (?,?,?,?,?,?,?,?,?)');$stmt->execute([$tenantId,$code,$name,$category,$capacity,$price,$image,$stock,$description]);$tentId=(int)$pdo->lastInsertId();
      $pdo->prepare('INSERT INTO galeri_tenda (id_tenda,urutan,label_slide,url_foto,is_utama) VALUES (?,?,?,?,1)')->execute([$tentId,1,'Tampak depan',$image]);
      $tagStmt=$pdo->prepare('INSERT INTO kelengkapan_tenda (id_tenda,nama_kelengkapan) VALUES (?,?)');foreach($tags as $tag)$tagStmt->execute([$tentId,$tag]);
    }
  }
  $options=[['basecamp','Ambil di Basecamp Alahan Panjang',0],['danau','Antar ke area Danau Diatas / Danau Dibawah',20000]];
  foreach($options as [$code,$name,$fee]){$q=$pdo->prepare('SELECT id_opsi FROM opsi_pengambilan WHERE id_admin=? AND kode_opsi=?');$q->execute([$tenantId,$code]);if(!$q->fetchColumn())$pdo->prepare('INSERT INTO opsi_pengambilan (id_admin,kode_opsi,nama_opsi,biaya_tambahan) VALUES (?,?,?,?)')->execute([$tenantId,$code,$name,$fee]);}
  $addons=[['ADD-MAT','Matras Spons',10000],['ADD-SB','Sleeping Bag',15000],['ADD-KOM','Kompor Portable + Gas',25000]];
  foreach($addons as [$code,$name,$price]){$q=$pdo->prepare('SELECT id_addon FROM addon_perlengkapan WHERE id_admin=? AND kode_addon=?');$q->execute([$tenantId,$code]);if(!$q->fetchColumn())$pdo->prepare('INSERT INTO addon_perlengkapan (id_admin,kode_addon,nama_addon,harga_per_malam,stok_total) VALUES (?,?,?,?,20)')->execute([$tenantId,$code,$name,$price]);}
  $pdo->commit();
  fwrite(STDOUT,"Data awal siap. PUBLIC_TENANT_ID=$tenantId\nAkun mitra: $username\nAtur PUBLIC_TENANT_ID=$tenantId di .env sebelum membuka pemesanan.\n");
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,"Seed gagal: ".$e->getMessage()."\n");exit(1);}
