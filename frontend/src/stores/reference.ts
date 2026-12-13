import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type { CountryReference, CurrencyReference, TimezoneReference } from '@/types/identity';

export const useReferenceStore = defineStore('reference', () => {
  const currencies = ref<CurrencyReference[]>([]);
  const countries = ref<CountryReference[]>([]);
  const timezones = ref<TimezoneReference[]>([]);
  const currenciesLoaded = ref<boolean>(false);

  async function ensureCurrencies(): Promise<CurrencyReference[]> {
    if (currenciesLoaded.value && currencies.value.length > 0) {
      return currencies.value;
    }
    const res = await apiClient.get<ApiSuccessResponse<CurrencyReference[]>>('/reference/currencies');
    currencies.value = res.data.data;
    currenciesLoaded.value = true;
    return currencies.value;
  }

  function getCurrency(code: string): CurrencyReference | undefined {
    const upper = code.trim().toUpperCase();
    return currencies.value.find((c) => c.code === upper);
  }

  return {
    currencies,
    countries,
    timezones,
    currenciesLoaded,
    ensureCurrencies,
    getCurrency,
  };
});
