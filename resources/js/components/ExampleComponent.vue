<template>
    <div class="message-model mt-8 p-4">
        <p > {{message}} </p>

        <div class="alert alert-success">
    Bootstrap is working! ✅
  </div>
    </div>
</template>

<script setup>
    import { ref } from 'vue'
    const message = ref("Hello from 123 Vue.js 1")
</script>

<style scoped>
.message-model {
    border: 1px solid yellow;
    text-align: center;
    border-radius: 10px;
    width: 80%;
    margin: auto;
    background-color: yellow;
}
.message-model p {
    font-weight: bold;
    font-size: 40px;
}
</style>