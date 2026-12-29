<?php
/**
 * Yasal sayfa metinleri, Türkçe (site dili tr_ ile başlıyorsa). Şablondur: hukukçuya kontrol ettirilmesi önerilir.
 *
 * Her tür bir işlev: $c (bağlam: Legal\Writer::context()) alır, array( 'title', 'slug', 'items' ) döndürür.
 * Öğeler: array( 'h2', metin ) | array( 'p', metin ) | array( 'ul', metin[] ) | array( 'table', başlıklar[], satırlar[][] ) | array( 'block', ad ).
 * Metinde {anahtar} yer tutucuları (bağlamdan, kaçışlı) ve <a href="{url:tür}">...</a> bağlantıları kullanılabilir.
 *
 * @package Candar\Toolkit
 */

defined( 'ABSPATH' ) || exit;

return array(
	'kvkk'       => static function ( array $c ): array {
		$items = array(
			array( 'p', '<strong>Son güncelleme:</strong> {date}' ),
			array( 'p', 'Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) 10. maddesi uyarınca, {site} sitesini kullanan ziyaretçilerin kişisel verilerinin nasıl işlendiğini açıklar.' ),
			array( 'h2', '1. Veri sorumlusu' ),
			array( 'p', 'Veri sorumlusu {name}' . ( '' !== $c['address'] ? ' ({address})' : '' ) . '. İletişim: {request_email}' . ( '' !== $c['phone'] ? ', {phone}' : '' ) . '.' ),
			array( 'h2', '2. İşlenen kişisel veriler' ),
			array(
				'table',
				array( 'Veri kategorisi', 'Örnek' ),
				array_merge(
					array(
						array( 'Kimlik', 'Ad, soyad' ),
						array( 'İletişim', 'E-posta adresi, telefon numarası, firma adı' ),
						array( 'Talep', 'Teklif ve iletişim formlarında yazdığınız mesaj, ilgilendiğiniz ürün' ),
						array( 'İşlem güvenliği', 'IP adresi, tarayıcı bilgisi, ziyaret zamanı (sunucu kayıtları)' ),
					),
					$c['analytics'] ? array( array( 'Kullanım istatistiği', 'Ziyaret edilen sayfalar, ziyaret süresi, cihaz türü (yalnız onay verirseniz)' ) ) : array()
				),
			),
			array( 'h2', '3. İşleme amaçları' ),
			array(
				'ul',
				array_merge(
					array(
						'Teklif, bilgi ve destek taleplerinizi yanıtlamak',
						'Sizinle iletişim kurmak ve ticari ilişkiyi yürütmek',
						'Sitenin güvenliğini sağlamak, kötüye kullanımı önlemek',
						'Yasal yükümlülükleri yerine getirmek (5651 sayılı Kanun kapsamında sunucu kayıtları)',
					),
					$c['analytics'] ? array( 'Sitenin nasıl kullanıldığını ölçmek ve iyileştirmek (onayınızla)' ) : array()
				),
			),
			array( 'h2', '4. Toplama yöntemi ve hukuki sebepler' ),
			array( 'p', 'Kişisel veriler, site üzerindeki formlar, e-posta ve telefon yoluyla ve siteyi ziyaret ettiğinizde sunucu tarafından otomatik olarak toplanır. Hukuki sebepler:' ),
			array(
				'ul',
				array_merge(
					array(
						'Bir sözleşmenin kurulması veya ifasıyla doğrudan ilgili olması (KVKK md. 5/2-c)',
						'Veri sorumlusunun hukuki yükümlülüğünü yerine getirmesi (md. 5/2-ç)',
						'Temel hak ve özgürlüklerinize zarar vermemek kaydıyla meşru menfaat (md. 5/2-f)',
					),
					$c['analytics'] ? array( 'Kullanım istatistikleri için açık rızanız (md. 5/1); rızanızı <a href="{url:cookies}#cookie-settings">çerez tercihlerinden</a> istediğiniz zaman geri alabilirsiniz' ) : array()
				),
			),
			array( 'h2', '5. Aktarım' ),
			array( 'p', 'Kişisel verileriniz yalnız hizmet aldığımız barındırma ve e-posta sağlayıcılarıyla, hizmetin gerektirdiği ölçüde ve yetkili kamu kurumlarıyla, yasal zorunluluk hâlinde paylaşılır.' . ( $c['analytics'] ? ' Onay verirseniz kullanım istatistikleri, sunucuları yurt dışında bulunan Google LLC (Google Analytics) tarafından işlenir; bu aktarım açık rızanıza dayanır (KVKK md. 9).' : '' ) ),
			array( 'h2', '6. Saklama süresi' ),
			array( 'p', 'Talep ve iletişim kayıtları talebin sonuçlanmasından itibaren {years} yıl, sunucu kayıtları ilgili mevzuatın öngördüğü süre boyunca saklanır; süre sonunda silinir veya anonim hâle getirilir.' ),
			array( 'h2', '7. Haklarınız (KVKK md. 11)' ),
			array(
				'ul',
				array(
					'Kişisel verilerinizin işlenip işlenmediğini öğrenme ve işlenmişse bilgi talep etme',
					'İşlenme amacını ve amacına uygun kullanılıp kullanılmadığını öğrenme',
					'Yurt içinde veya yurt dışında aktarıldığı üçüncü kişileri bilme',
					'Eksik veya yanlış işlenmişse düzeltilmesini, şartları oluştuğunda silinmesini veya yok edilmesini isteme',
					'Bu işlemlerin aktarıldığı üçüncü kişilere bildirilmesini isteme',
					'Otomatik sistemlerle analiz sonucu aleyhinize bir sonuç çıkmasına itiraz etme',
					'Kanuna aykırı işleme nedeniyle zarara uğramanız hâlinde zararın giderilmesini talep etme',
				),
			),
			array( 'h2', '8. Başvuru' ),
			array( 'p', 'Taleplerinizi {request_email} adresine e-posta ile' . ( '' !== $c['address'] ? ' veya {address} adresine yazılı olarak' : '' ) . ' iletebilirsiniz. Başvurunuz en geç 30 gün içinde ücretsiz yanıtlanır.' ),
		);
		return array(
			'title' => 'KVKK Aydınlatma Metni',
			'slug'  => 'kvkk-aydinlatma-metni',
			'items' => $items,
		);
	},

	'cookies'    => static function ( array $c ): array {
		$items = array(
			array( 'p', '<strong>Son güncelleme:</strong> {date}' ),
			array( 'h2', 'Çerez nedir?' ),
			array( 'p', 'Çerezler, bir siteyi ziyaret ettiğinizde tarayıcınıza kaydedilen küçük metin dosyalarıdır. Sitenin çalışması, tercihlerinizin hatırlanması ve' . ( $c['analytics'] ? ' onay verirseniz sitenin nasıl kullanıldığının ölçülmesi' : ' güvenliği' ) . ' için kullanılır.' ),
			array( 'h2', 'Bu sitede kullanılan çerezler' ),
			array( 'block', 'candar/cookie-table' ),
			array( 'p', 'Sitede reklam veya sizi başka sitelerde izleyen çerez kullanılmaz.' ),
			array( 'h2', 'Hukuki sebep' ),
			array( 'p', 'Zorunlu çerezler sitenin çalışması için gereklidir ve meşru menfaate dayanır (KVKK md. 5/2-f).' . ( $c['analytics'] ? ' Analitik çerezler yalnız açık rızanızla (md. 5/1) kullanılır.' : '' ) ),
		);
		if ( $c['analytics'] ) {
			$items[] = array( 'h2', 'Yurt dışına aktarım' );
			$items[] = array( 'p', 'Analitik çerezlerle toplanan veriler, sunucuları yurt dışında bulunan Google LLC tarafından işlenir. Bu aktarım açık rızanıza dayanır (KVKK md. 9).' );
		}
		$items[] = array( 'h2', 'Tercihlerinizi yönetme' );
		$items[] = array( 'p', ( $c['consent'] ? 'Tercihlerinizi yukarıdaki düğmeyle veya sayfanın altındaki "{cookie_link}" bağlantısıyla istediğiniz zaman değiştirebilirsiniz. ' : '' ) . 'Çerezleri tarayıcınızın ayarlarından da silebilir veya engelleyebilirsiniz; zorunlu çerezler engellenirse sitenin bazı bölümleri çalışmayabilir.' );
		$items[] = array( 'h2', 'İletişim' );
		$items[] = array( 'p', 'Sorularınız için {request_email} adresine yazabilirsiniz. Kişisel verilerin işlenmesi hakkında ayrıntı: <a href="{url:kvkk}">KVKK Aydınlatma Metni</a>.' );
		return array(
			'title' => 'Çerez Politikası',
			'slug'  => 'cerez-politikasi',
			'items' => $items,
		);
	},

	'privacy'    => static function ( array $c ): array {
		return array(
			'title' => 'Gizlilik Bildirimi',
			'slug'  => 'gizlilik-bildirimi',
			'items' => array(
				array( 'p', '<strong>Son güncelleme:</strong> {date}' ),
				array( 'p', 'Bu bildirim, {site} sitesinde kişisel verilerinizin nasıl toplandığını, kullanıldığını ve korunduğunu özetler. Ayrıntılı bilgi <a href="{url:kvkk}">KVKK Aydınlatma Metni</a> ve <a href="{url:cookies}">Çerez Politikası</a> sayfalarındadır.' ),
				array( 'h2', 'Veri sorumlusu' ),
				array( 'p', '{name}' . ( '' !== $c['address'] ? ', {address}' : '' ) . '. E-posta: {request_email}.' ),
				array( 'h2', 'Toplanan veriler' ),
				array(
					'ul',
					array_merge(
						array(
							'Formlarda veya e-postada paylaştığınız ad, firma, e-posta, telefon ve mesaj',
							'Sunucu kayıtları: IP adresi, tarayıcı bilgisi, ziyaret zamanı, istenen sayfa',
							'Sitenin çalışması için gerekli çerezler',
						),
						$c['analytics'] ? array( 'Onay verirseniz kullanım istatistikleri (ziyaret edilen sayfalar, cihaz türü)' ) : array()
					),
				),
				array( 'h2', 'Kullanım amaçları' ),
				array( 'p', 'Taleplerinizi yanıtlamak, sizinle iletişim kurmak, siteyi güvenli tutmak ve yasal yükümlülükleri yerine getirmek' . ( $c['analytics'] ? '; onayınızla sitenin kullanımını ölçmek' : '' ) . '. Verileriniz pazarlama amacıyla satılmaz veya kiralanmaz.' ),
				array( 'h2', 'Hukuki sebepler' ),
				array( 'p', 'Sözleşmenin kurulması veya ifası, hukuki yükümlülük ve meşru menfaat (KVKK md. 5/2-c, ç, f)' . ( $c['analytics'] ? '; kullanım istatistikleri için açık rıza (md. 5/1)' : '' ) . '.' ),
				array( 'h2', 'Paylaşım' ),
				array( 'p', 'Veriler yalnız barındırma ve e-posta hizmeti aldığımız firmalarla, hizmetin gerektirdiği ölçüde ve yasal zorunlulukta yetkili kurumlarla paylaşılır.' . ( $c['analytics'] ? ' Kullanım istatistikleri Google LLC (Google Analytics) tarafından yurt dışında işlenir.' : '' ) ),
				array( 'h2', 'Saklama' ),
				array( 'p', 'İletişim ve talep kayıtları {years} yıl, sunucu kayıtları 5651 sayılı Kanun ve ilgili mevzuatın öngördüğü süre boyunca saklanır.' ),
				array( 'h2', 'Haklarınız ve başvuru' ),
				array( 'p', 'KVKK md. 11 kapsamındaki haklarınız için {request_email} adresine yazabilirsiniz. Başvurular en geç 30 gün içinde yanıtlanır.' ),
				array( 'h2', 'Değişiklikler' ),
				array( 'p', 'Bu bildirim gerektiğinde güncellenir; güncel hâli her zaman bu sayfadadır. Sayfanın başındaki tarih son değişikliği gösterir.' ),
			),
		);
	},

	'imprint'    => static function ( array $c ): array {
		$items = array(
			array( 'p', 'Türk Ticaret Kanunu md. 1524 uyarınca bilgi toplumu hizmetlerine ilişkin bilgiler.' ),
			array( 'block', 'candar/imprint-table' ),
			array( 'h2', 'Site hakkında' ),
			array( 'p', '{site}, {name} tarafından işletilir. Sitedeki içerikler bilgilendirme amaçlıdır; ayrıntı için <a href="{url:disclaimer}">Sorumluluk Reddi</a> sayfasına bakınız.' ),
		);
		if ( '' !== $c['brand_note'] ) {
			$items[] = array( 'p', '{brand_note}' );
		}
		if ( '' !== $c['brands'] ) {
			$items[] = array( 'p', '{brands} adları ve logoları sahiplerinin tescilli markalarıdır; sitede yalnız ürünleri tanıtmak için kullanılır.' );
		}
		return array(
			'title' => 'Künye',
			'slug'  => 'kunye',
			'items' => $items,
		);
	},

	'disclaimer' => static function ( array $c ): array {
		$items = array(
			array( 'p', '<strong>Son güncelleme:</strong> {date}' ),
			array( 'h2', 'Ürün bilgileri' ),
			array( 'p', 'Sitedeki ürün açıklamaları, teknik özellikler ve görseller bilgilendirme amaçlıdır. Üreticiler ürünlerinde önceden haber vermeden değişiklik yapabilir; satın almadan önce güncel bilgiyi bizden teyit ediniz.' ),
		);
		if ( $c['catalog'] ) {
			$items[] = array( 'h2', 'Fiyat ve stok' );
			$items[] = array( 'p', 'Sitede gösterilen fiyatlar ve stok durumları bilgi amaçlıdır ve teklif niteliği taşımaz. Geçerli fiyat, kur ve teslim süresi size iletilen yazılı teklifte belirtilir.' );
		}
		$items[] = array( 'h2', 'Doğruluk' );
		$items[] = array( 'p', 'İçeriklerin doğru ve güncel olması için özen gösterilir; ancak hata veya eksiklik olabilir. Bu bilgilere dayanarak yapılan işlemlerden doğan zararlardan {name} sorumlu tutulamaz.' );
		$items[] = array( 'h2', 'Dış bağlantılar' );
		$items[] = array( 'p', 'Sitedeki bağlantılar başka sitelere gidebilir. Bu sitelerin içeriğinden ve gizlilik uygulamalarından ilgili site sahipleri sorumludur.' );
		$items[] = array( 'h2', 'Fikri mülkiyet' );
		$items[] = array( 'p', 'Sitedeki metin, tasarım ve görseller izinsiz kopyalanamaz.' . ( '' !== $c['brands'] ? ' {brands} adları ve logoları sahiplerinin tescilli markalarıdır.' : ' Sitede geçen marka adları ve logolar sahiplerine aittir.' ) );
		$items[] = array( 'h2', 'Değişiklikler' );
		$items[] = array( 'p', 'Bu metin gerektiğinde güncellenir; güncel hâli her zaman bu sayfadadır.' );
		$items[] = array( 'h2', 'İletişim' );
		$items[] = array( 'p', 'Sorularınız için {email_any} adresine yazabilirsiniz. Şirket bilgileri: <a href="{url:imprint}">Künye</a>.' );
		return array(
			'title' => 'Sorumluluk Reddi',
			'slug'  => 'sorumluluk-reddi',
			'items' => $items,
		);
	},
);
