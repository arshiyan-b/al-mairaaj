const number = new Intl.NumberFormat("en-PK", { maximumFractionDigits: 2 });

/** "Rs. 1,500" */
export const rupees = (amount) => `Rs. ${number.format(Number(amount) || 0)}`;

export const PAYMENT_METHODS = {
  easypaisa: "EasyPaisa",
  jazzcash: "JazzCash",
  bank: "Bank transfer",
};

/** For use in a sentence: "by bank transfer" */
export const methodName = (id) => (id === "bank" ? "bank transfer" : PAYMENT_METHODS[id] || id);
