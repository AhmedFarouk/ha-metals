<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Market\Adapters\{
    LivePriceEgyptAdapter,ISaghaEgyptAdapter,ISaghaCountryAdapter,EDahabEgyptAdapter,GoldPriceLiveEgyptAdapter,BankLiveEgyptAdapter,
    XausGlobalAdapter,XausIntradayAdapter,NetDaniaGoldAdapter,YahooUsdEgpAdapter,MetalsDevAdapter,LivePriceCountryGoldAdapter,
    LivePriceCountrySilverAdapter,YahooFxGenericAdapter,ZahabPriceCountryAdapter,OpenErFxAdapter,GoldApiComAdapter,
    MasarifUaeAdapter,GoldPriceSaudiAdapter,GenericAdapter,CbeFxAdapter,UaeRetailAdapter,UsSpotHtmlAdapter,YahooMetalsAdapter,GoldApiIoAdapter,MetalsDevLbmaAdapter
};

final class AdapterFactory
{
    public static function make(string $adapter):SourceAdapter
    {
        return match($adapter){
            'liveprice_eg'=>new LivePriceEgyptAdapter(),
            'liveprice_country_gold'=>new LivePriceCountryGoldAdapter(),
            'liveprice_country_silver'=>new LivePriceCountrySilverAdapter(),
            'isagha_eg'=>new ISaghaEgyptAdapter(),
            'isagha_country'=>new ISaghaCountryAdapter(),
            'zahabprice_country'=>new ZahabPriceCountryAdapter(),
            'edahab_eg'=>new EDahabEgyptAdapter(),
            'gold_price_live_eg'=>new GoldPriceLiveEgyptAdapter(),
            'banklive_eg'=>new BankLiveEgyptAdapter(),
            'xaus_global'=>new XausGlobalAdapter(),
            'xaus_intraday'=>new XausIntradayAdapter(),
            'netdania_gold'=>new NetDaniaGoldAdapter(),
            'gold_api_com'=>new GoldApiComAdapter(),
            'masarif_uae'=>new MasarifUaeAdapter(),
            'gold_price_saudi'=>new GoldPriceSaudiAdapter(),
            'open_er_fx'=>new OpenErFxAdapter(),
            'yahoo_usd_egp'=>new YahooUsdEgpAdapter(),
            'yahoo_fx_generic'=>new YahooFxGenericAdapter(),
            'metals_dev_daily'=>new MetalsDevAdapter(),
            'metals_dev_lbma'=>new MetalsDevLbmaAdapter(),
            'cbe_fx'=>new CbeFxAdapter(),
            'igold_ae'=>new UaeRetailAdapter(),
            'gulfnews_ae'=>new UaeRetailAdapter(),
            'paisabazaar_ae'=>new UaeRetailAdapter(),
            'kitco'=>new UsSpotHtmlAdapter(),
            'apmex'=>new UsSpotHtmlAdapter(),
            'jmbullion'=>new UsSpotHtmlAdapter(),
            'monex'=>new UsSpotHtmlAdapter(),
            'yahoo_metals'=>new YahooMetalsAdapter(),
            'goldapi_io'=>new GoldApiIoAdapter(),
            'generic'=>new GenericAdapter(),
            default=>throw new \InvalidArgumentException('Unknown source adapter: '.$adapter),
        };
    }
    public static function options():array
    {
        return [
            'zahabprice_country'=>'ZahabPrice — multi-country local market',
            'liveprice_eg'=>'LivePriceOfGold — Egypt legacy-compatible parser',
            'liveprice_country_gold'=>'LivePriceOfGold — country gold',
            'liveprice_country_silver'=>'LivePriceOfGold — country silver',
            'isagha_eg'=>'iSagha Egypt','isagha_country'=>'iSagha — Egypt/UAE/Saudi',
            'edahab_eg'=>'eDahab Egypt','gold_price_live_eg'=>'Gold Price Live Egypt','banklive_eg'=>'BankLive Egypt',
            'masarif_uae'=>'Masarif UAE','igold_ae'=>'iGold UAE','gulfnews_ae'=>'Gulf News UAE','paisabazaar_ae'=>'PaisaBazaar UAE','gold_price_saudi'=>'GoldPriceSaudi',
            'xaus_global'=>'XAUS Global','xaus_intraday'=>'XAUS Intraday','netdania_gold'=>'NetDania Gold','gold_api_com'=>'Gold-API.com keyless','goldapi_io'=>'GoldAPI.io','yahoo_metals'=>'Yahoo Finance Metals',
            'kitco'=>'Kitco','apmex'=>'APMEX','jmbullion'=>'JM Bullion','monex'=>'Monex',
            'generic'=>'Generic JSON / Regex',
            'metals_dev_daily'=>'Metals.dev','metals_dev_lbma'=>'LBMA via Metals.dev','cbe_fx'=>'Central Bank of Egypt FX','open_er_fx'=>'Open ExchangeRate-API','yahoo_usd_egp'=>'Yahoo USD/EGP','yahoo_fx_generic'=>'Yahoo FX',
        ];
    }
}
