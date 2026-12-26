<script setup>
import { computed, ref, watch } from 'vue';
const props = defineProps({ ranks: Array, errors: Object, regular: [String, Number] });
const pricing = defineModel({ required: true });
const query = ref('');
const page = ref(0);
const filtered = computed(() => props.ranks.filter(rank => (rank.name + ' ' + rank.code).toLowerCase().includes(query.value.toLowerCase())));
const rows = computed(() => filtered.value.slice(page.value * 8, page.value * 8 + 8));
const byRank = computed(() => Object.fromEntries(pricing.value.prices.map(row => [row.rank, row])));
const priceErrors = computed(() => Object.fromEntries(pricing.value.prices.map((row, index) => [row.rank, props.errors?.['prices.' + index + '.price']])));
watch(() => props.errors, () => {
  const rank = props.ranks.findIndex(r => priceErrors.value[r.id]);
  if (rank >= 0 && !rows.value.some(r => r.id === props.ranks[rank].id)) {
    query.value = '';
    page.value = Math.floor(rank / 8);
  }
});
const higher = computed(() => props.regular !== '' && props.regular != null && pricing.value.prices.some(row => Number(row.price) > Number(props.regular)));
</script>
<template>
  <section class="space-y-5 border-t border-slate-200 pt-6">
    <template v-if="ranks.length">
      <h2 class="font-semibold">ランク別価格（税抜）</h2>
      <p class="text-sm text-slate-600">円単位の整数で入力します。空欄なら通常価格、0なら無料です。</p>
      <input v-model="query" class="field" placeholder="ランク名・コードで検索" aria-label="ランク検索" @input="page = 0" />
      <div class="grid gap-3 sm:grid-cols-2">
        <label v-for="rank in rows" :key="rank.id" class="min-w-0 break-all text-sm">{{ rank.name }}（{{ rank.code }}）
          <input v-model="byRank[rank.id].price" class="field" inputmode="numeric" placeholder="通常価格" :aria-invalid="!!priceErrors[rank.id]" />
          <span v-if="priceErrors[rank.id]" role="alert" class="block text-red-700">{{ priceErrors[rank.id] }}</span>
        </label>
      </div>
      <div v-if="filtered.length > 8" class="flex justify-between text-sm"><button type="button" :disabled="!page" @click="page--">前へ</button>{{ page + 1 }} / {{ Math.ceil(filtered.length / 8) }}<button type="button" :disabled="(page+1)*8 >= filtered.length" @click="page++">次へ</button></div>
      <p v-if="higher" role="alert" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">通常価格を超えるランク別価格が含まれます。金額をご確認ください。</p>
    </template>
    <div class="flex items-center justify-between"><h2 class="font-semibold">期間限定セール</h2><button type="button" class="nav-link" @click="pricing.sales.push({ rank: null, price: '', start: '', end: '' })">＋ セールを追加</button></div>
    <p class="text-sm leading-6 text-slate-600">価格は円単位の整数です。日本時間で開始から終了直前まで。対象が同じ期間は重複できません。適用できる価格のうち最安値を使います。</p>
    <div v-for="(sale, i) in pricing.sales" :key="i" class="grid gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-2">
      <label v-if="ranks.length">対象<select v-model="sale.rank" class="field"><option :value="null">全員</option><option v-for="r in ranks" :key="r.id" :value="r.id">{{ r.name }}</option></select></label>
      <span v-else>全員向け</span>
      <label>セール価格（税抜）<input v-model="sale.price" class="field" inputmode="numeric" /><span v-if="errors?.['sales.' + i + '.price']" role="alert" class="block text-red-700">{{ errors['sales.' + i + '.price'] }}</span></label>
      <label>開始<input v-model="sale.start" type="datetime-local" step="1" class="field" /><span v-if="errors?.['sales.' + i + '.start']" role="alert" class="block text-red-700">{{ errors['sales.' + i + '.start'] }}</span></label>
      <label>終了<input v-model="sale.end" type="datetime-local" step="1" class="field" /><span v-if="errors?.['sales.' + i + '.end']" role="alert" class="block text-red-700">{{ errors['sales.' + i + '.end'] }}</span></label>
      <button type="button" class="text-left text-red-700" @click="pricing.sales.splice(i,1)">セールを削除</button>
    </div>
  </section>
</template>
